<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Helpers\Validator;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\User;
use PDOException;

/**
 * Group management business logic and authorization.
 *
 * Every public method receives the acting user's ID and checks
 * permissions itself, so controllers (or crafted requests) cannot skip
 * a check. Access failures throw HttpException (403/404); validation and
 * business-rule failures return a result array:
 *
 *   ['success' => bool, 'message' => string, 'errors' => [...], 'status' => int]
 */
final class GroupService
{
    /** Currencies offered when creating a group (display only in the MVP). */
    public const CURRENCIES = ['USD', 'EUR', 'GBP', 'BDT', 'INR', 'CAD', 'AUD'];

    private Group $groups;
    private GroupMember $members;
    private User $users;

    public function __construct(?Group $groups = null, ?GroupMember $members = null, ?User $users = null)
    {
        $this->groups = $groups ?? new Group();
        $this->members = $members ?? new GroupMember();
        $this->users = $users ?? new User();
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
     * @return array{group: array<string, mixed>, membership: array<string, mixed>, members: array<int, array<string, mixed>>}
     */
    public function details(int $groupId, int $userId): array
    {
        $context = $this->requireMember($groupId, $userId);
        $context['members'] = $this->members->activeMembers($groupId);

        return $context;
    }

    // ------------------------------------------------------------------
    // Group commands
    // ------------------------------------------------------------------

    /** @param array<string, mixed> $input */
    public function create(int $userId, array $input): array
    {
        $errors = Validator::validateGroup($input);

        $currency = strtoupper(trim((string) ($input['currency_code'] ?? 'USD')));
        if (!in_array($currency, self::CURRENCIES, true)) {
            $errors['currency_code'] = 'Please choose a supported currency.';
        }

        if ($errors !== []) {
            return self::fail('Please fix the highlighted errors below.', $errors);
        }

        [$name, $description] = self::cleanDetails($input);

        // Group row and the creator's admin membership must be saved together.
        $groupId = Database::transaction(function () use ($name, $description, $userId, $currency): int {
            $groupId = $this->groups->create($name, $description, $userId, $currency);
            $this->members->add($groupId, $userId, GroupMember::ROLE_ADMIN);

            return $groupId;
        });

        return self::ok('Group created. You are its admin.', ['group_id' => $groupId]);
    }

    /** @param array<string, mixed> $input */
    public function update(int $groupId, int $actorId, array $input): array
    {
        $this->requireAdmin($groupId, $actorId);

        $errors = Validator::validateGroup($input);
        if ($errors !== []) {
            return self::fail('Please fix the highlighted errors below.', $errors);
        }

        [$name, $description] = self::cleanDetails($input);
        $this->groups->update($groupId, $name, $description);

        return self::ok('Group details updated.');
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

    public function addMember(int $groupId, int $actorId, string $email): array
    {
        $this->requireAdmin($groupId, $actorId);

        $email = strtolower(trim($email));
        if ($error = Validator::validateEmail($email)) {
            return self::fail($error, ['email' => $error]);
        }

        $user = $this->users->findByEmail($email);
        if ($user === null) {
            $message = 'No registered user found with this email.';
            return self::fail($message, ['email' => $message], 404);
        }

        $userId = (int) $user['id'];
        $alreadyMember = 'This user is already a member of this group.';

        try {
            $result = Database::transaction(function () use ($groupId, $userId, $alreadyMember): ?array {
                $existing = $this->members->find($groupId, $userId, true);

                if ($existing !== null && $existing['status'] === 'active') {
                    return self::fail($alreadyMember, ['email' => $alreadyMember], 409);
                }

                if ($existing !== null) {
                    // Former member: reuse the row so the unique key is respected.
                    $this->members->reactivate($groupId, $userId, GroupMember::ROLE_MEMBER);
                } else {
                    $this->members->add($groupId, $userId, GroupMember::ROLE_MEMBER);
                }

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
                'user_id'   => $userId,
                'full_name' => $user['full_name'],
                'email'     => $user['email'],
                'role'      => GroupMember::ROLE_MEMBER,
            ],
        ]);
    }

    public function removeMember(int $groupId, int $actorId, int $targetUserId): array
    {
        $this->requireAdmin($groupId, $actorId);

        if ($targetUserId === $actorId) {
            return self::fail('Use "Leave group" to remove yourself.');
        }

        return Database::transaction(function () use ($groupId, $targetUserId): array {
            $target = $this->members->find($groupId, $targetUserId, true);

            if ($target === null || $target['status'] !== 'active') {
                return self::fail('This user is not a member of this group.', [], 404);
            }

            if ($target['role'] === GroupMember::ROLE_ADMIN
                && $this->members->countActive($groupId, GroupMember::ROLE_ADMIN, true) <= 1) {
                return self::fail('A group must always have at least one admin.');
            }

            $this->members->deactivate($groupId, $targetUserId);

            return self::ok('Member removed. Their past expenses and settlements are kept.');
        });
    }

    public function changeRole(int $groupId, int $actorId, int $targetUserId, string $role): array
    {
        $this->requireAdmin($groupId, $actorId);

        if (!in_array($role, GroupMember::ROLES, true)) {
            return self::fail('Please choose a valid role.');
        }

        return Database::transaction(function () use ($groupId, $targetUserId, $role): array {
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

            return self::ok($role === GroupMember::ROLE_ADMIN ? 'Member promoted to admin.' : 'Admin changed to member.');
        });
    }

    public function leave(int $groupId, int $userId): array
    {
        $context = $this->requireMember($groupId, $userId);

        return Database::transaction(function () use ($groupId, $userId, $context): array {
            if ($context['membership']['role'] === GroupMember::ROLE_ADMIN
                && $this->members->countActive($groupId, GroupMember::ROLE_ADMIN, true) <= 1) {
                $message = $this->members->countActive($groupId) <= 1
                    ? 'You are the only member. Delete the group instead of leaving it.'
                    : 'You are the only admin. Promote another member to admin before leaving.';

                return self::fail($message);
            }

            $this->members->deactivate($groupId, $userId);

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
