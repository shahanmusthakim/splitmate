<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Helpers\Validator;
use App\Models\AuditLog;
use App\Models\FinancialPeriod;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\MembershipHistory;
use App\Models\User;
use PDOException;

/**
 * Group management business logic, authorization, lifecycle controls,
 * and late-joiner membership stint tracking.
 */
final class GroupService
{
    /** Currencies offered when creating a group (display only in the MVP). */
    public const CURRENCIES = ['USD', 'EUR', 'GBP', 'BDT', 'INR', 'CAD', 'AUD'];

    private Group $groups;
    private GroupMember $members;
    private User $users;
    private MembershipHistory $history;
    private FinancialPeriod $periods;
    private AuditService $audit;
    private NotificationService $notifications;

    public function __construct(
        ?Group $groups = null,
        ?GroupMember $members = null,
        ?User $users = null,
        ?MembershipHistory $history = null,
        ?FinancialPeriod $periods = null,
        ?AuditService $audit = null,
        ?NotificationService $notifications = null
    ) {
        $this->groups = $groups ?? new Group();
        $this->members = $members ?? new GroupMember();
        $this->users = $users ?? new User();
        $this->history = $history ?? new MembershipHistory();
        $this->periods = $periods ?? new FinancialPeriod();
        $this->audit = $audit ?? new AuditService(null, $this);
        $this->notifications = $notifications ?? new NotificationService(null, $this->members);
    }

    // ------------------------------------------------------------------
    // Authorization
    // ------------------------------------------------------------------

    /**
     * The user must be an active member of an existing group.
     *
     * @return array{group: array<string, mixed>, membership: array<string, mixed>}
     */
    public function requireMember(int $groupId, int $userId): array
    {
        $group = $this->groups->findById($groupId);
        if ($group === null) {
            throw new HttpException(404, 'This group could not be found.');
        }

        $membership = $this->members->find($groupId, $userId);
        if ($membership === null || $membership['status'] !== 'active') {
            throw new HttpException(403, 'You do not have access to this group.');
        }

        return ['group' => $group, 'membership' => $membership];
    }

    /** @return array{group: array<string, mixed>, membership: array<string, mixed>} */
    public function requireAdmin(int $groupId, int $userId): array
    {
        $context = $this->requireMember($groupId, $userId);

        if ($context['membership']['role'] !== GroupMember::ROLE_ADMIN) {
            throw new HttpException(403, 'Only group admins can perform this action.');
        }

        return $context;
    }

    // ------------------------------------------------------------------
    // Queries
    // ------------------------------------------------------------------

    /** @return array<int, array<string, mixed>> */
    public function listForUser(int $userId): array
    {
        return $this->groups->listForUser($userId);
    }

    /**
     * @return array{group: array<string, mixed>, membership: array<string, mixed>, members: array<int, array<string, mixed>>, membershipHistory: array<int, array<string, mixed>>}
     */
    public function details(int $groupId, int $userId): array
    {
        $context = $this->requireMember($groupId, $userId);
        $members = $this->members->activeMembers($groupId);
        $historyRows = $this->history->listForGroup($groupId);

        $activeFromByUser = [];
        foreach ($historyRows as $stint) {
            if ($stint['effective_to'] === null) {
                $activeFromByUser[(int) $stint['user_id']] = (string) $stint['effective_from'];
            }
        }

        foreach ($members as &$member) {
            $uid = (int) $member['user_id'];
            $member['effective_from'] = $activeFromByUser[$uid] ?? substr((string) ($member['joined_at'] ?? date('Y-m-d')), 0, 10);
        }
        unset($member);

        $context['members'] = $members;
        $context['membershipHistory'] = $historyRows;

        return $context;
    }

    /**
     * Members whose membership history covers $date (for expense eligibility / splitting).
     *
     * @return array<int, array<string, mixed>>
     */
    public function eligibleMembersOnDate(int $groupId, string $date): array
    {
        return $this->history->eligibleUsersOnDate($groupId, $date);
    }

    public function isUserEligibleOnDate(int $groupId, int $userId, string $date): bool
    {
        return $this->history->isEligibleOnDate($groupId, $userId, $date);
    }

    public function isClosed(array $group): bool
    {
        return ($group['status'] ?? Group::STATUS_ACTIVE) === Group::STATUS_CLOSED;
    }

    // ------------------------------------------------------------------
    // Group commands
    // ------------------------------------------------------------------

    /** @param array<string, mixed> $input */
    public function create(int $userId, array $input): array
    {
        $errors = Validator::validateGroup($input, true);

        $currency = strtoupper(trim((string) ($input['currency_code'] ?? 'USD')));
        if (!in_array($currency, self::CURRENCIES, true)) {
            $errors['currency_code'] = 'Please choose a supported currency.';
        }

        if ($errors !== []) {
            return self::fail('Please fix the highlighted errors below.', $errors);
        }

        [$name, $description] = self::cleanDetails($input);
        $groupType = trim((string) ($input['group_type'] ?? Group::TYPE_ONE_TIME));
        if (!in_array($groupType, Group::TYPES, true)) {
            $groupType = Group::TYPE_ONE_TIME;
        }
        $startDateRaw = trim((string) ($input['start_date'] ?? ''));
        $startDate = $startDateRaw !== '' ? $startDateRaw : date('Y-m-d');
        $endDateRaw = trim((string) ($input['end_date'] ?? ''));
        $endDate = $endDateRaw !== '' ? $endDateRaw : null;

        // Group row, creator admin membership, initial stint, and starting period save atomically.
        $groupId = Database::transaction(function () use (
            $name,
            $description,
            $userId,
            $currency,
            $groupType,
            $startDate,
            $endDate
        ): int {
            $groupId = $this->groups->create($name, $description, $userId, $currency, $groupType, $startDate, $endDate);
            $this->members->add($groupId, $userId, GroupMember::ROLE_ADMIN);
            $this->history->recordJoin($groupId, $userId, GroupMember::ROLE_ADMIN, $startDate, $userId, 'Group creator');
            $this->periods->findOrCreateForDate($groupId, $startDate, $userId);
            $this->audit->recordCreate(
                $groupId,
                $userId,
                AuditLog::ENTITY_GROUP,
                $groupId,
                [
                    'name'          => $name,
                    'currency_code' => $currency,
                    'group_type'    => $groupType,
                    'start_date'    => $startDate,
                    'end_date'      => $endDate,
                ]
            );

            return $groupId;
        });

        return self::ok('Group created. You are its admin.', ['group_id' => $groupId]);
    }

    /** @param array<string, mixed> $input */
    public function update(int $groupId, int $actorId, array $input): array
    {
        $context = $this->requireAdmin($groupId, $actorId);
        if ($this->isClosed($context['group'])) {
            return self::fail('This group is closed and read-only. Reopen it before editing.', [], 409);
        }

        $input['existing_start_date'] = (string) ($context['group']['start_date'] ?? date('Y-m-d'));
        $errors = Validator::validateGroup($input, false);
        if ($errors !== []) {
            return self::fail('Please fix the highlighted errors below.', $errors);
        }

        [$name, $description] = self::cleanDetails($input);
        $endDateRaw = array_key_exists('end_date', $input)
            ? trim((string) ($input['end_date'] ?? ''))
            : (string) ($context['group']['end_date'] ?? '');
        $endDate = $endDateRaw !== '' ? $endDateRaw : null;

        Database::transaction(function () use ($groupId, $actorId, $context, $name, $description, $endDate): void {
            $this->groups->updateLifecycle($groupId, $name, $description, $endDate);
            $this->audit->recordUpdate(
                $groupId,
                $actorId,
                AuditLog::ENTITY_GROUP,
                $groupId,
                [
                    'name'        => $context['group']['name'],
                    'description' => $context['group']['description'],
                    'end_date'    => $context['group']['end_date'] ?? null,
                ],
                [
                    'name'        => $name,
                    'description' => $description,
                    'end_date'    => $endDate,
                ]
            );
        });

        return self::ok('Group details updated.');
    }

    public function closeGroup(int $groupId, int $actorId, ?string $reason = null): array
    {
        $context = $this->requireAdmin($groupId, $actorId);
        if ($this->isClosed($context['group'])) {
            return self::fail('This group is already closed.', [], 409);
        }

        $cleanReason = trim((string) ($reason ?? ''));
        $resolvedReason = $cleanReason !== '' ? mb_substr($cleanReason, 0, 255, 'UTF-8') : null;

        Database::transaction(function () use ($groupId, $actorId, $context, $resolvedReason): void {
            $this->groups->close($groupId, $actorId);
            $this->audit->recordLifecycle(
                $groupId,
                $actorId,
                AuditLog::ENTITY_GROUP,
                $groupId,
                AuditLog::ACTION_CLOSE,
                ['status' => Group::STATUS_ACTIVE],
                ['status' => Group::STATUS_CLOSED],
                null,
                $resolvedReason
            );
            $this->notifications->notifyGroupLifecycleChanged(
                $groupId,
                (string) $context['group']['name'],
                'closed',
                $actorId
            );
        });

        return self::ok('Group closed. Financial records are now read-only.');
    }

    public function reopenGroup(int $groupId, int $actorId, ?string $reason = null): array
    {
        $context = $this->requireAdmin($groupId, $actorId);
        if (!$this->isClosed($context['group'])) {
            return self::fail('This group is already active.', [], 409);
        }

        $cleanReason = trim((string) ($reason ?? ''));
        $resolvedReason = $cleanReason !== '' ? mb_substr($cleanReason, 0, 255, 'UTF-8') : null;

        Database::transaction(function () use ($groupId, $actorId, $context, $resolvedReason): void {
            $this->groups->reopen($groupId);
            $this->audit->recordLifecycle(
                $groupId,
                $actorId,
                AuditLog::ENTITY_GROUP,
                $groupId,
                AuditLog::ACTION_REOPEN,
                ['status' => Group::STATUS_CLOSED],
                ['status' => Group::STATUS_ACTIVE],
                null,
                $resolvedReason
            );
            $this->notifications->notifyGroupLifecycleChanged(
                $groupId,
                (string) $context['group']['name'],
                'reopened',
                $actorId
            );
        });

        return self::ok('Group reopened for financial operations.');
    }

    public function delete(int $groupId, int $actorId, string $confirmName): array
    {
        $context = $this->requireAdmin($groupId, $actorId);

        if (trim($confirmName) !== $context['group']['name']) {
            return self::fail(
                'The group was not deleted.',
                ['confirm_name' => 'Type the exact group name to confirm deletion.']
            );
        }

        $this->groups->delete($groupId);

        return self::ok('The group "' . $context['group']['name'] . '" was deleted.');
    }

    // ------------------------------------------------------------------
    // Membership commands
    // ------------------------------------------------------------------

    public function addMember(
        int $groupId,
        int $actorId,
        string $email,
        ?string $effectiveFrom = null
    ): array {
        $context = $this->requireAdmin($groupId, $actorId);
        if ($this->isClosed($context['group'])) {
            return self::fail('This group is closed. Reopen it before adding members.', [], 409);
        }

        $email = strtolower(trim($email));
        if ($error = Validator::validateEmail($email)) {
            return self::fail($error, ['email' => $error]);
        }

        $joinDate = ($effectiveFrom !== null && trim($effectiveFrom) !== '')
            ? trim($effectiveFrom)
            : date('Y-m-d');
        if ($dateErr = Validator::validateCalendarDate($joinDate, 'Join effective date')) {
            return self::fail($dateErr, ['effective_from' => $dateErr]);
        }

        $groupStart = (string) ($context['group']['start_date'] ?? '');
        if ($groupStart !== '' && $joinDate < $groupStart) {
            $msg = "Join effective date cannot be earlier than the group start date ({$groupStart}).";
            return self::fail($msg, ['effective_from' => $msg]);
        }

        $user = $this->users->findByEmail($email);
        if ($user === null) {
            $message = 'No registered user found with this email.';
            return self::fail($message, ['email' => $message], 404);
        }

        $userId = (int) $user['id'];
        $alreadyMember = 'This user is already a member of this group.';

        try {
            $result = Database::transaction(function () use ($groupId, $actorId, $userId, $joinDate, $alreadyMember): ?array {
                $existing = $this->members->find($groupId, $userId, true);

                if ($existing !== null && $existing['status'] === 'active') {
                    return self::fail($alreadyMember, ['email' => $alreadyMember], 409);
                }

                if ($existing !== null) {
                    // Former member: reuse row cleanly and open a new membership_history stint.
                    $this->members->reactivate($groupId, $userId, GroupMember::ROLE_MEMBER);
                    $note = 'Re-added to group';
                } else {
                    $this->members->add($groupId, $userId, GroupMember::ROLE_MEMBER);
                    $note = 'Added to group';
                }

                $this->history->recordJoin($groupId, $userId, GroupMember::ROLE_MEMBER, $joinDate, $actorId, $note);
                $this->audit->recordLifecycle(
                    $groupId,
                    $actorId,
                    AuditLog::ENTITY_MEMBER,
                    $userId,
                    AuditLog::ACTION_ADD_MEMBER,
                    null,
                    ['role' => GroupMember::ROLE_MEMBER, 'effective_from' => $joinDate],
                    $userId,
                    $note
                );

                return null;
            });
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') { // Unique key hit by a simultaneous request.
                return self::fail($alreadyMember, ['email' => $alreadyMember], 409);
            }
            throw $exception;
        }

        if ($result !== null) {
            return $result;
        }

        return self::ok($user['full_name'] . ' was added to the group.', [
            'member' => [
                'user_id'        => $userId,
                'full_name'      => $user['full_name'],
                'email'          => $user['email'],
                'role'           => GroupMember::ROLE_MEMBER,
                'effective_from' => $joinDate,
            ],
        ]);
    }

    public function removeMember(int $groupId, int $actorId, int $targetUserId, ?string $effectiveTo = null): array
    {
        $context = $this->requireAdmin($groupId, $actorId);
        if ($this->isClosed($context['group'])) {
            return self::fail('This group is closed. Reopen it before removing members.', [], 409);
        }

        if ($targetUserId === $actorId) {
            return self::fail('Use "Leave group" to remove yourself.');
        }

        $endDate = ($effectiveTo !== null && trim($effectiveTo) !== '') ? trim($effectiveTo) : date('Y-m-d');
        if ($dateErr = Validator::validateCalendarDate($endDate, 'Removal date')) {
            return self::fail($dateErr, ['effective_to' => $dateErr]);
        }

        return Database::transaction(function () use ($groupId, $actorId, $targetUserId, $endDate): array {
            $target = $this->members->find($groupId, $targetUserId, true);

            if ($target === null || $target['status'] !== 'active') {
                return self::fail('This user is not a member of this group.', [], 404);
            }

            if ($target['role'] === GroupMember::ROLE_ADMIN
                && $this->members->countActive($groupId, GroupMember::ROLE_ADMIN, true) <= 1) {
                return self::fail('A group must always have at least one admin.');
            }

            $this->members->deactivate($groupId, $targetUserId);
            $this->history->closeActiveStint($groupId, $targetUserId, $endDate, $actorId, 'Removed by admin');
            $this->audit->recordLifecycle(
                $groupId,
                $actorId,
                AuditLog::ENTITY_MEMBER,
                $targetUserId,
                AuditLog::ACTION_REMOVE_MEMBER,
                ['status' => 'active', 'role' => $target['role']],
                ['status' => 'inactive', 'effective_to' => $endDate],
                $targetUserId
            );

            return self::ok('Member removed. Their past expenses and deposits stay in group history.');
        });
    }

    public function changeRole(int $groupId, int $actorId, int $targetUserId, string $role): array
    {
        $context = $this->requireAdmin($groupId, $actorId);
        if ($this->isClosed($context['group'])) {
            return self::fail('This group is closed. Reopen it before changing roles.', [], 409);
        }

        if (!in_array($role, GroupMember::ROLES, true)) {
            return self::fail('Please choose a valid role.');
        }

        return Database::transaction(function () use ($groupId, $actorId, $targetUserId, $role): array {
            $target = $this->members->find($groupId, $targetUserId, true);

            if ($target === null || $target['status'] !== 'active') {
                return self::fail('This user is not a member of this group.', [], 404);
            }

            if ($target['role'] === $role) {
                return self::ok('No change needed.');
            }

            if ($role === GroupMember::ROLE_MEMBER
                && $this->members->countActive($groupId, GroupMember::ROLE_ADMIN, true) <= 1) {
                return self::fail('A group must always have at least one admin. Promote someone else first.');
            }

            $this->members->setRole($groupId, $targetUserId, $role);
            $this->history->updateRoleOnActiveStint($groupId, $targetUserId, $role);
            $this->audit->recordLifecycle(
                $groupId,
                $actorId,
                AuditLog::ENTITY_MEMBER,
                $targetUserId,
                AuditLog::ACTION_CHANGE_ROLE,
                ['role' => $target['role']],
                ['role' => $role],
                $targetUserId
            );

            return self::ok($role === GroupMember::ROLE_ADMIN ? 'Member promoted to admin.' : 'Admin changed to member.');
        });
    }

    public function leave(int $groupId, int $userId): array
    {
        $context = $this->requireMember($groupId, $userId);
        if ($this->isClosed($context['group'])) {
            return self::fail('This group is closed. Reopen it before leaving.', [], 409);
        }

        return Database::transaction(function () use ($groupId, $userId, $context): array {
            if ($context['membership']['role'] === GroupMember::ROLE_ADMIN
                && $this->members->countActive($groupId, GroupMember::ROLE_ADMIN, true) <= 1) {
                $message = $this->members->countActive($groupId) <= 1
                    ? 'You are the only member. Delete the group instead of leaving it.'
                    : 'You are the only admin. Promote another member to admin before leaving.';

                return self::fail($message);
            }

            $leaveDate = date('Y-m-d');
            $this->members->deactivate($groupId, $userId);
            $this->history->closeActiveStint($groupId, $userId, $leaveDate, $userId, 'Left group');
            $this->audit->recordLifecycle(
                $groupId,
                $userId,
                AuditLog::ENTITY_MEMBER,
                $userId,
                AuditLog::ACTION_REMOVE_MEMBER,
                ['status' => 'active'],
                ['status' => 'inactive', 'effective_to' => $leaveDate],
                $userId,
                'Left group'
            );

            return self::ok('You left "' . $context['group']['name'] . '". Its history is kept for the other members.');
        });
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $input
     * @return array{0: string, 1: ?string}
     */
    private static function cleanDetails(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));

        return [$name, $description === '' ? null : $description];
    }

    /** @param array<string, mixed> $extra */
    private static function ok(string $message, array $extra = []): array
    {
        return array_merge(['success' => true, 'message' => $message, 'errors' => [], 'status' => 200], $extra);
    }

    /** @param array<string, string> $errors */
    private static function fail(string $message, array $errors = [], int $status = 422): array
    {
        return ['success' => false, 'message' => $message, 'errors' => $errors, 'status' => $status];
    }
}
