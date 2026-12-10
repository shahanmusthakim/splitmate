<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Helpers\Money;
use App\Helpers\Validator;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseSplit;
use App\Models\Group;
use App\Models\GroupDeposit;
use App\Models\GroupMember;

/**
 * Expense management business logic, admin-only financial control,
 * late-joiner eligibility verification, soft reversals, audit logging,
 * and transactional equal splitting.
 */
final class ExpenseService
{
    private Expense $expenses;
    private ExpenseSplit $splits;
    private GroupMember $members;
    private GroupService $groupService;
    private SplitService $splitter;
    private GroupDeposit $deposits;
    private Group $groups;
    private FinancialPeriodService $periods;
    private AuditService $audit;
    private NotificationService $notifications;

    public function __construct(
        ?Expense $expenses = null,
        ?ExpenseSplit $splits = null,
        ?GroupMember $members = null,
        ?GroupService $groupService = null,
        ?SplitService $splitter = null,
        ?GroupDeposit $deposits = null,
        ?Group $groups = null,
        ?FinancialPeriodService $periods = null,
        ?AuditService $audit = null,
        ?NotificationService $notifications = null
    ) {
        $this->expenses = $expenses ?? new Expense();
        $this->splits = $splits ?? new ExpenseSplit();
        $this->members = $members ?? new GroupMember();
        $this->groups = $groups ?? new Group();
        $this->groupService = $groupService ?? new GroupService($this->groups, $this->members);
        $this->splitter = $splitter ?? new SplitService();
        $this->deposits = $deposits ?? new GroupDeposit();
        $this->periods = $periods ?? new FinancialPeriodService(null, $this->groups, $this->groupService, null, $this->deposits);
        $this->audit = $audit ?? new AuditService(null, $this->groupService);
        $this->notifications = $notifications ?? new NotificationService(null, $this->members);
    }

    /**
     * Paginated, filtered expenses for a group (viewable by any active member).
     *
     * @param array{q?: string, paid_by?: int|string|null, date_from?: string, date_to?: string, category?: string, period_id?: int|string, include_reversed?: bool} $filters
     * @return array<string, mixed>
     */
    public function listForGroup(
        int $groupId,
        int $actorId,
        array $filters = [],
        int $page = 1,
        int $perPage = 10
    ): array {
        $context = $this->groupService->requireMember($groupId, $actorId);
        $isAdmin = $context['membership']['role'] === GroupMember::ROLE_ADMIN;

        if (!$isAdmin) {
            $filters['include_reversed'] = false;
        }

        $paginated = $this->expenses->paginateForGroup($groupId, $filters, $page, $perPage);
        $expenseIds = array_map(static fn (array $row): int => (int) $row['id'], $paginated['items']);
        $splitsByExpense = $this->splits->forExpenses($expenseIds);

        foreach ($paginated['items'] as &$item) {
            $expenseId = (int) $item['id'];
            $itemSplits = $splitsByExpense[$expenseId] ?? [];
            $item['splits'] = $itemSplits;
            $item['participant_count'] = count($itemSplits);
            $item['amount_cents'] = Money::fromDecimalString((string) $item['amount']);
            $item['is_pool_expense'] = $item['paid_by'] === null;
            $item['paid_by_name'] = $item['paid_by'] === null ? 'Group Balance' : (string) $item['paid_by_name'];
            $item['can_manage'] = $isAdmin && (($item['status'] ?? Expense::STATUS_ACTIVE) === Expense::STATUS_ACTIVE);

            $userShareCents = null;
            foreach ($itemSplits as $split) {
                if ((int) $split['user_id'] === $actorId) {
                    $userShareCents = Money::fromDecimalString((string) $split['amount']);
                    break;
                }
            }
            $item['user_share_cents'] = $userShareCents;
        }
        unset($item);

        return $paginated;
    }

    /**
     * Eligible group members on $date (used to auto-filter late joiners in UI and API).
     *
     * @return array<int, array<string, mixed>>
     */
    public function eligibleMembersForDate(int $groupId, int $actorId, string $date): array
    {
        $this->groupService->requireMember($groupId, $actorId);
        if (Validator::validateCalendarDate($date) !== null) {
            return [];
        }

        return $this->groupService->eligibleMembersOnDate($groupId, $date);
    }

    /**
     * Load an expense for editing (Group Admin ONLY; active group & active expense only).
     *
     * @return array{group: array<string, mixed>, expense: array<string, mixed>, members: array<int, array<string, mixed>>, participant_ids: array<int, int>}
     */
    public function getForEdit(int $groupId, int $expenseId, int $actorId): array
    {
        $context = $this->requireAdminExpense($groupId, $expenseId, $actorId);
        $splits = $this->splits->forExpense($expenseId);

        return [
            'group'           => $context['group'],
            'expense'         => $context['expense'],
            'members'         => $this->members->activeMembers($groupId),
            'participant_ids' => array_map(static fn (array $s): int => (int) $s['user_id'], $splits),
        ];
    }

    /**
     * Create a group expense and equal splits atomically (Group Admin ONLY).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(int $groupId, int $actorId, array $input): array
    {
        $context = $this->groupService->requireAdmin($groupId, $actorId);
        if ($this->groupService->isClosed($context['group'])) {
            return self::fail('This group is closed. Reopen it before adding expenses.', [], 409);
        }

        $currency = (string) ($context['group']['currency_code'] ?? 'USD');
        $groupName = (string) ($context['group']['name'] ?? 'Group');

        $validated = $this->validateAndVerifyMembers($groupId, $input);
        if ($validated['errors'] !== []) {
            return self::fail('Please fix the highlighted errors below.', $validated['errors']);
        }

        $shares = $this->splitter->splitEqually($validated['amount_cents'], $validated['participant_ids']);
        $amountDecimal = Money::toDecimal($validated['amount_cents']);

        $txResult = Database::transaction(function () use (
            $groupId,
            $validated,
            $amountDecimal,
            $actorId,
            $shares,
            $groupName,
            $currency
        ): array {
            $this->groups->lockRow($groupId);
            $period = $this->periods->resolveOpenPeriodForDate($groupId, $validated['expense_date'], $actorId);
            $periodId = (int) $period['id'];

            if ($validated['paid_by'] === null) {
                $pool = $this->deposits->poolSummary($groupId, null, true);
                if ($validated['amount_cents'] > $pool['available_cents']) {
                    $availableFormatted = Money::format($pool['available_cents'], $currency);
                    return self::fail(
                        "Insufficient Group Balance. Available pool balance is {$availableFormatted}.",
                        ['amount' => "Amount exceeds available Group Balance ({$availableFormatted}). Record a deposit or choose an individual payer."]
                    );
                }
            }

            $expenseId = $this->expenses->create(
                $groupId,
                $validated['paid_by'],
                $validated['description'],
                $amountDecimal,
                $validated['expense_date'],
                $actorId,
                $periodId,
                $validated['category']
            );
            $this->splits->insertMany($expenseId, $shares);

            $this->audit->recordCreate(
                $groupId,
                $actorId,
                AuditLog::ENTITY_GROUP_EXPENSE,
                $expenseId,
                [
                    'paid_by'             => $validated['paid_by'],
                    'financial_period_id' => $periodId,
                    'category'            => $validated['category'],
                    'description'         => $validated['description'],
                    'amount'              => $amountDecimal,
                    'expense_date'        => $validated['expense_date'],
                    'participants'        => $validated['participant_ids'],
                ]
            );

            $this->notifications->notifyGroupExpenseChanged(
                $groupId,
                $groupName,
                $currency,
                $expenseId,
                'created',
                $validated['amount_cents'],
                $validated['description'],
                $validated['expense_date'],
                $actorId
            );

            return ['success' => true, 'expense_id' => $expenseId];
        });

        if (empty($txResult['success'])) {
            return $txResult;
        }

        return self::ok('Expense added and split equally.', [
            'expense_id' => $txResult['expense_id'],
            'shares'     => $shares,
        ]);
    }

    /**
     * Update an expense and recalculate its equal splits atomically (Group Admin ONLY).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(int $groupId, int $expenseId, int $actorId, array $input): array
    {
        $context = $this->requireAdminExpense($groupId, $expenseId, $actorId);
        $currency = (string) ($context['group']['currency_code'] ?? 'USD');
        $groupName = (string) ($context['group']['name'] ?? 'Group');

        $validated = $this->validateAndVerifyMembers($groupId, $input);
        if ($validated['errors'] !== []) {
            return self::fail('Please fix the highlighted errors below.', $validated['errors']);
        }

        $shares = $this->splitter->splitEqually($validated['amount_cents'], $validated['participant_ids']);
        $amountDecimal = Money::toDecimal($validated['amount_cents']);

        $txResult = Database::transaction(function () use (
            $groupId,
            $expenseId,
            $actorId,
            $validated,
            $amountDecimal,
            $shares,
            $groupName,
            $currency
        ): array {
            $this->groups->lockRow($groupId);
            $locked = $this->expenses->findById($expenseId, true);
            if ($locked === null || ($locked['status'] ?? 'active') === 'reversed') {
                throw new HttpException(409, 'This expense has already been reversed.');
            }

            $period = $this->periods->resolveOpenPeriodForDate($groupId, $validated['expense_date'], $actorId);
            $periodId = (int) $period['id'];

            if ($validated['paid_by'] === null) {
                $pool = $this->deposits->poolSummary($groupId, $expenseId, true);
                if ($validated['amount_cents'] > $pool['available_cents']) {
                    $availableFormatted = Money::format($pool['available_cents'], $currency);
                    return self::fail(
                        "Insufficient Group Balance. Available pool balance is {$availableFormatted}.",
                        ['amount' => "Amount exceeds available Group Balance ({$availableFormatted})."]
                    );
                }
            }

            $oldSplits = $this->splits->forExpense($expenseId);

            $this->expenses->update(
                $expenseId,
                $validated['paid_by'],
                $validated['description'],
                $amountDecimal,
                $validated['expense_date'],
                $actorId,
                $periodId,
                $validated['category']
            );
            $this->splits->replaceForExpense($expenseId, $shares);

            $this->audit->recordUpdate(
                $groupId,
                $actorId,
                AuditLog::ENTITY_GROUP_EXPENSE,
                $expenseId,
                [
                    'paid_by'             => $locked['paid_by'],
                    'financial_period_id' => $locked['financial_period_id'],
                    'category'            => $locked['category'] ?? 'other',
                    'description'         => $locked['description'],
                    'amount'              => $locked['amount'],
                    'expense_date'        => $locked['expense_date'],
                    'participants'        => array_map(static fn (array $s): int => (int) $s['user_id'], $oldSplits),
                ],
                [
                    'paid_by'             => $validated['paid_by'],
                    'financial_period_id' => $periodId,
                    'category'            => $validated['category'],
                    'description'         => $validated['description'],
                    'amount'              => $amountDecimal,
                    'expense_date'        => $validated['expense_date'],
                    'participants'        => $validated['participant_ids'],
                ]
            );

            $this->notifications->notifyGroupExpenseChanged(
                $groupId,
                $groupName,
                $currency,
                $expenseId,
                'updated',
                $validated['amount_cents'],
                $validated['description'],
                $validated['expense_date'],
                $actorId
            );

            return ['success' => true];
        });

        if (empty($txResult['success'])) {
            return $txResult;
        }

        return self::ok('Expense updated and splits recalculated.', [
            'expense_id' => $expenseId,
            'shares'     => $shares,
        ]);
    }

    /**
     * Soft-reverse a group expense while preserving audit trail and notifying members (Group Admin ONLY).
     *
     * @return array<string, mixed>
     */
    public function reverse(int $groupId, int $expenseId, int $actorId, ?string $reason = null): array
    {
        $context = $this->requireAdminExpense($groupId, $expenseId, $actorId);
        $currency = (string) ($context['group']['currency_code'] ?? 'USD');
        $groupName = (string) ($context['group']['name'] ?? 'Group');

        $cleanReason = trim((string) ($reason ?? ''));
        $resolvedReason = $cleanReason !== '' ? mb_substr($cleanReason, 0, 255, 'UTF-8') : null;

        Database::transaction(function () use (
            $groupId,
            $expenseId,
            $actorId,
            $resolvedReason,
            $groupName,
            $currency
        ): void {
            $this->groups->lockRow($groupId);
            $locked = $this->expenses->findById($expenseId, true);
            if ($locked === null || ($locked['status'] ?? 'active') === 'reversed') {
                throw new HttpException(409, 'This expense has already been reversed.');
            }

            $this->expenses->reverse($expenseId, $actorId, $resolvedReason);

            $this->audit->recordReverse(
                $groupId,
                $actorId,
                AuditLog::ENTITY_GROUP_EXPENSE,
                $expenseId,
                ['status' => 'active', 'amount' => $locked['amount']],
                ['status' => 'reversed'],
                null,
                $resolvedReason
            );

            $this->notifications->notifyGroupExpenseChanged(
                $groupId,
                $groupName,
                $currency,
                $expenseId,
                'reversed',
                Money::fromDecimalString((string) $locked['amount']),
                (string) $locked['description'],
                (string) $locked['expense_date'],
                $actorId
            );
        });

        return self::ok('Expense "' . $context['expense']['description'] . '" reversed.');
    }

    /** Backwards-compatible alias delegating to non-destructive soft-reversal. */
    public function delete(int $groupId, int $expenseId, int $actorId): array
    {
        return $this->reverse($groupId, $expenseId, $actorId, 'Reversed by admin');
    }

    // ------------------------------------------------------------------
    // Internal validation & authorization helpers
    // ------------------------------------------------------------------

    /**
     * Require group admin role, verify expense belongs to group, and enforce active group & expense state.
     *
     * @return array{group: array<string, mixed>, membership: array<string, mixed>, expense: array<string, mixed>}
     */
    private function requireAdminExpense(int $groupId, int $expenseId, int $actorId): array
    {
        $context = $this->groupService->requireAdmin($groupId, $actorId);
        $expense = $this->expenses->findById($expenseId);

        if ($expense === null || (int) $expense['group_id'] !== $groupId) {
            throw new HttpException(404, 'This expense could not be found.');
        }

        if ($this->groupService->isClosed($context['group'])) {
            throw new HttpException(409, 'This group is closed. Reopen it before modifying expenses.');
        }

        if (($expense['status'] ?? Expense::STATUS_ACTIVE) === Expense::STATUS_REVERSED) {
            throw new HttpException(409, 'Reversed expenses cannot be modified.');
        }

        $context['expense'] = $expense;

        return $context;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{errors: array<string, string>, description: string, amount_cents: int, expense_date: string, paid_by: ?int, category: string, participant_ids: array<int, int>}
     */
    private function validateAndVerifyMembers(int $groupId, array $input): array
    {
        $parsed = Validator::validateExpense($input);
        $errors = $parsed['errors'];

        $activeMembers = $this->members->activeMembers($groupId);
        $activeById = [];
        foreach ($activeMembers as $member) {
            $activeById[(int) $member['user_id']] = $member;
        }

        $paidBy = $parsed['paid_by'];
        if (!isset($errors['paid_by']) && $paidBy !== null && !isset($activeById[$paidBy])) {
            $errors['paid_by'] = 'The selected payer must be an active member of this group.';
        }

        $expenseDate = trim((string) ($input['expense_date'] ?? ''));
        $participantIds = $parsed['participant_ids'];

        if (!isset($errors['participants'])) {
            foreach ($participantIds as $pid) {
                if (!isset($activeById[$pid])) {
                    $errors['participants'] = 'All selected participants must be active members of this group.';
                    break;
                }

                // Late-joining member rule (§7): member must have been eligible on $expenseDate.
                if (!isset($errors['expense_date']) && !$this->groupService->isUserEligibleOnDate($groupId, $pid, $expenseDate)) {
                    $memberName = (string) $activeById[$pid]['full_name'];
                    $errors['participants'] = "{$memberName} was not an eligible member on {$expenseDate} (joined after that date or outside an active stint).";
                    break;
                }
            }
        }

        return [
            'errors'          => $errors,
            'description'     => trim((string) ($input['description'] ?? '')),
            'amount_cents'    => (int) ($parsed['amount_cents'] ?? 0),
            'expense_date'    => $expenseDate,
            'paid_by'         => $paidBy,
            'category'        => $parsed['category'],
            'participant_ids' => $participantIds,
        ];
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
