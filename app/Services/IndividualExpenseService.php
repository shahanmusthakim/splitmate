<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Helpers\Money;
use App\Helpers\Validator;
use App\Models\AuditLog;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\IndividualExpense;

/**
 * Manages individual member fines, penalties, extra bills, and custom charges.
 *
 * Security & financial rules:
 *  - Admin ONLY can create, edit, or reverse individual charges (403 for members).
 *  - Targets exactly ONE active member of the group; never split across other members
 *    and does not deduct from shared Group Balance.
 *  - Preserves audit history and dispatches transactional in-app notifications.
 */
final class IndividualExpenseService
{
    private IndividualExpense $items;
    private Group $groups;
    private GroupMember $members;
    private GroupService $groupService;
    private FinancialPeriodService $periods;
    private AuditService $audit;
    private NotificationService $notifications;

    public function __construct(
        ?IndividualExpense $items = null,
        ?Group $groups = null,
        ?GroupMember $members = null,
        ?GroupService $groupService = null,
        ?FinancialPeriodService $periods = null,
        ?AuditService $audit = null,
        ?NotificationService $notifications = null
    ) {
        $this->items = $items ?? new IndividualExpense();
        $this->groups = $groups ?? new Group();
        $this->members = $members ?? new GroupMember();
        $this->groupService = $groupService ?? new GroupService($this->groups, $this->members);
        $this->periods = $periods ?? new FinancialPeriodService(null, $this->groups, $this->groupService, null, null, $this->items);
        $this->audit = $audit ?? new AuditService(null, $this->groupService);
        $this->notifications = $notifications ?? new NotificationService(null, $this->members);
    }

    /**
     * List individual charges visible to the actor:
     *  - Admins see all group individual charges (or optionally filtered by member/period).
     *  - Regular members only see their own individual charges.
     *
     * @return array{items: array<int, array<string, mixed>>, total_cents: int, my_total_cents: int, member_totals_cents: array<int, int>}
     */
    public function forGroup(
        int $groupId,
        int $actorId,
        ?int $filterUserId = null,
        ?int $periodId = null,
        bool $includeReversed = false
    ): array {
        $context = $this->groupService->requireMember($groupId, $actorId);
        $isAdmin = $context['membership']['role'] === GroupMember::ROLE_ADMIN;

        $effectiveUserFilter = $isAdmin ? $filterUserId : $actorId;
        $rows = $this->items->listForGroup(
            $groupId,
            $effectiveUserFilter,
            $periodId,
            $isAdmin ? $includeReversed : false,
            200
        );

        $visibleTotalCents = 0;
        foreach ($rows as &$row) {
            $cents = Money::fromDecimalString((string) $row['amount']);
            $row['amount_cents'] = $cents;
            if (($row['status'] ?? IndividualExpense::STATUS_ACTIVE) === IndividualExpense::STATUS_ACTIVE) {
                $visibleTotalCents += $cents;
            }
        }
        unset($row);

        $memberTotals = $this->items->memberTotalsForGroup($groupId, $periodId);

        return [
            'items'               => $rows,
            'total_cents'         => $isAdmin ? $this->items->sumActiveForGroup($groupId, $periodId) : $visibleTotalCents,
            'my_total_cents'      => $memberTotals[$actorId] ?? 0,
            'member_totals_cents' => $isAdmin ? $memberTotals : [$actorId => ($memberTotals[$actorId] ?? 0)],
        ];
    }

    /** @return array{group: array<string, mixed>, item: array<string, mixed>, members: array<int, array<string, mixed>>} */
    public function getForEdit(int $groupId, int $itemId, int $actorId): array
    {
        $context = $this->groupService->requireAdmin($groupId, $actorId);
        if ($this->groupService->isClosed($context['group'])) {
            throw new HttpException(409, 'This group is closed. Reopen it before editing individual charges.');
        }

        $row = $this->items->findById($itemId);
        if ($row === null || (int) $row['group_id'] !== $groupId) {
            throw new HttpException(404, 'Individual charge not found.');
        }

        if (($row['status'] ?? IndividualExpense::STATUS_ACTIVE) === IndividualExpense::STATUS_REVERSED) {
            throw new HttpException(409, 'Reversed records cannot be edited.');
        }

        return [
            'group'   => $context['group'],
            'item'    => $row,
            'members' => $this->members->activeMembers($groupId),
        ];
    }

    /**
     * Create an individual fine, penalty, extra bill, or custom charge (Admin ONLY).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(int $groupId, int $actorId, array $input): array
    {
        $context = $this->groupService->requireAdmin($groupId, $actorId);
        if ($this->groupService->isClosed($context['group'])) {
            return self::fail('This group is closed. Reopen it before adding individual charges.', [], 409);
        }

        $currency = (string) ($context['group']['currency_code'] ?? 'USD');
        $groupName = (string) ($context['group']['name'] ?? 'Group');

        $validated = Validator::validateIndividualExpense($input);
        $errors = $validated['errors'];
        $targetUserId = $validated['user_id'] ?? 0;

        if (!isset($errors['user_id'])) {
            $membership = $this->members->find($groupId, $targetUserId);
            if ($membership === null || $membership['status'] !== 'active') {
                $errors['user_id'] = 'Individual charges can only target active members of this group.';
            }
        }

        if ($errors !== []) {
            return self::fail('Please fix the highlighted errors below.', $errors);
        }

        $amountCents = (int) $validated['amount_cents'];
        $amountDecimal = Money::toDecimal($amountCents);
        $expenseType = $validated['expense_type'];
        $description = $validated['description'];
        $expenseDate = $validated['expense_date'];

        $itemId = Database::transaction(function () use (
            $groupId,
            $actorId,
            $targetUserId,
            $expenseType,
            $description,
            $amountCents,
            $amountDecimal,
            $expenseDate,
            $groupName,
            $currency
        ): int {
            $this->groups->lockRow($groupId);
            $period = $this->periods->resolveOpenPeriodForDate($groupId, $expenseDate, $actorId);
            $periodId = (int) $period['id'];

            $itemId = $this->items->create(
                $groupId,
                $targetUserId,
                $periodId,
                $expenseType,
                $description,
                $amountDecimal,
                $expenseDate,
                $actorId
            );

            $this->audit->recordCreate(
                $groupId,
                $actorId,
                AuditLog::ENTITY_INDIVIDUAL_EXPENSE,
                $itemId,
                [
                    'user_id'             => $targetUserId,
                    'financial_period_id' => $periodId,
                    'expense_type'        => $expenseType,
                    'description'         => $description,
                    'amount'              => $amountDecimal,
                    'expense_date'        => $expenseDate,
                ],
                $targetUserId
            );

            $this->notifications->notifyIndividualExpenseChanged(
                $groupId,
                $groupName,
                $currency,
                $targetUserId,
                $itemId,
                'created',
                $expenseType,
                $amountCents,
                $description,
                $expenseDate
            );

            return $itemId;
        });

        return self::ok('Individual charge recorded and member notified.', ['individual_expense_id' => $itemId]);
    }

    /**
     * Edit an active individual expense with audit snapshot + member notification (Admin ONLY).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(int $groupId, int $itemId, int $actorId, array $input): array
    {
        $context = $this->groupService->requireAdmin($groupId, $actorId);
        if ($this->groupService->isClosed($context['group'])) {
            return self::fail('This group is closed. Reopen it before editing individual charges.', [], 409);
        }

        $currency = (string) ($context['group']['currency_code'] ?? 'USD');
        $groupName = (string) ($context['group']['name'] ?? 'Group');

        $existing = $this->items->findById($itemId);
        if ($existing === null || (int) $existing['group_id'] !== $groupId) {
            throw new HttpException(404, 'Individual charge not found.');
        }

        if (($existing['status'] ?? IndividualExpense::STATUS_ACTIVE) === IndividualExpense::STATUS_REVERSED) {
            return self::fail('Reversed individual charges cannot be edited.', [], 409);
        }

        $validated = Validator::validateIndividualExpense($input);
        $errors = $validated['errors'];
        $targetUserId = $validated['user_id'] ?? 0;

        if (!isset($errors['user_id'])) {
            $membership = $this->members->find($groupId, $targetUserId);
            if ($membership === null || $membership['status'] !== 'active') {
                $errors['user_id'] = 'Individual charges can only target active members of this group.';
            }
        }

        if ($errors !== []) {
            return self::fail('Please fix the highlighted errors below.', $errors);
        }

        $amountCents = (int) $validated['amount_cents'];
        $amountDecimal = Money::toDecimal($amountCents);
        $expenseType = $validated['expense_type'];
        $description = $validated['description'];
        $expenseDate = $validated['expense_date'];

        Database::transaction(function () use (
            $groupId,
            $itemId,
            $actorId,
            $existing,
            $targetUserId,
            $expenseType,
            $description,
            $amountCents,
            $amountDecimal,
            $expenseDate,
            $groupName,
            $currency
        ): void {
            $this->groups->lockRow($groupId);
            $locked = $this->items->findById($itemId, true);
            if ($locked === null || ($locked['status'] ?? 'active') === 'reversed') {
                throw new HttpException(409, 'This individual charge was already reversed.');
            }

            $period = $this->periods->resolveOpenPeriodForDate($groupId, $expenseDate, $actorId);
            $periodId = (int) $period['id'];

            $this->items->update(
                $itemId,
                $targetUserId,
                $periodId,
                $expenseType,
                $description,
                $amountDecimal,
                $expenseDate,
                $actorId
            );

            $this->audit->recordUpdate(
                $groupId,
                $actorId,
                AuditLog::ENTITY_INDIVIDUAL_EXPENSE,
                $itemId,
                [
                    'user_id'             => (int) $locked['user_id'],
                    'financial_period_id' => $locked['financial_period_id'],
                    'expense_type'        => $locked['expense_type'],
                    'description'         => $locked['description'],
                    'amount'              => $locked['amount'],
                    'expense_date'        => $locked['expense_date'],
                ],
                [
                    'user_id'             => $targetUserId,
                    'financial_period_id' => $periodId,
                    'expense_type'        => $expenseType,
                    'description'         => $description,
                    'amount'              => $amountDecimal,
                    'expense_date'        => $expenseDate,
                ],
                $targetUserId
            );

            $this->notifications->notifyIndividualExpenseChanged(
                $groupId,
                $groupName,
                $currency,
                $targetUserId,
                $itemId,
                'updated',
                $expenseType,
                $amountCents,
                $description,
                $expenseDate
            );

            if ((int) $existing['user_id'] !== $targetUserId) {
                $this->notifications->notifyIndividualExpenseChanged(
                    $groupId,
                    $groupName,
                    $currency,
                    (int) $existing['user_id'],
                    $itemId,
                    'reversed',
                    (string) $existing['expense_type'],
                    Money::fromDecimalString((string) $existing['amount']),
                    (string) $existing['description'],
                    (string) $existing['expense_date']
                );
            }
        });

        return self::ok('Individual charge updated and audit log recorded.');
    }

    /**
     * Soft-reverse an individual charge preserving history and notifying member (Admin ONLY).
     *
     * @return array<string, mixed>
     */
    public function reverse(int $groupId, int $itemId, int $actorId, ?string $reason = null): array
    {
        $context = $this->groupService->requireAdmin($groupId, $actorId);
        if ($this->groupService->isClosed($context['group'])) {
            return self::fail('This group is closed. Reopen it before reversing individual charges.', [], 409);
        }

        $currency = (string) ($context['group']['currency_code'] ?? 'USD');
        $groupName = (string) ($context['group']['name'] ?? 'Group');

        $existing = $this->items->findById($itemId);
        if ($existing === null || (int) $existing['group_id'] !== $groupId) {
            throw new HttpException(404, 'Individual charge not found.');
        }

        if (($existing['status'] ?? IndividualExpense::STATUS_ACTIVE) === IndividualExpense::STATUS_REVERSED) {
            return self::fail('This individual charge has already been reversed.', [], 409);
        }

        $cleanReason = trim((string) ($reason ?? ''));
        $resolvedReason = $cleanReason !== '' ? mb_substr($cleanReason, 0, 255, 'UTF-8') : null;

        Database::transaction(function () use (
            $groupId,
            $itemId,
            $actorId,
            $resolvedReason,
            $groupName,
            $currency
        ): void {
            $this->groups->lockRow($groupId);
            $locked = $this->items->findById($itemId, true);
            if ($locked === null || ($locked['status'] ?? 'active') === 'reversed') {
                throw new HttpException(409, 'This individual charge has already been reversed.');
            }

            $this->items->reverse($itemId, $actorId, $resolvedReason);

            $targetUserId = (int) $locked['user_id'];
            $this->audit->recordReverse(
                $groupId,
                $actorId,
                AuditLog::ENTITY_INDIVIDUAL_EXPENSE,
                $itemId,
                ['status' => 'active', 'amount' => $locked['amount']],
                ['status' => 'reversed'],
                $targetUserId,
                $resolvedReason
            );

            $this->notifications->notifyIndividualExpenseChanged(
                $groupId,
                $groupName,
                $currency,
                $targetUserId,
                $itemId,
                'reversed',
                (string) $locked['expense_type'],
                Money::fromDecimalString((string) $locked['amount']),
                (string) $locked['description'],
                (string) $locked['expense_date']
            );
        });

        return self::ok('Individual charge reversed and member notified.');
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
