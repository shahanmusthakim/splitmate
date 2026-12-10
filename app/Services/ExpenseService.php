<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Helpers\Money;
use App\Helpers\Validator;
use App\Models\Expense;
use App\Models\ExpenseSplit;
use App\Models\Group;
use App\Models\GroupDeposit;
use App\Models\GroupMember;

/**
 * Expense management business logic, authorization, and transactional splitting.
 *
 * Authorization & payment rules:
 *  - Viewing/adding expenses: any active member of the group.
 *  - Editing/deleting an expense: the group admin OR the expense's creator
 *    (provided they are still an active member of the group).
 *  - Payment source defaults to the shared Group Balance (paid_by = null) and
 *    rejects expenses exceeding the available pool; an active individual payer is optional.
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

    public function __construct(
        ?Expense $expenses = null,
        ?ExpenseSplit $splits = null,
        ?GroupMember $members = null,
        ?GroupService $groupService = null,
        ?SplitService $splitter = null,
        ?GroupDeposit $deposits = null,
        ?Group $groups = null
    ) {
        $this->expenses = $expenses ?? new Expense();
        $this->splits = $splits ?? new ExpenseSplit();
        $this->members = $members ?? new GroupMember();
        $this->groups = $groups ?? new Group();
        $this->groupService = $groupService ?? new GroupService($this->groups, $this->members);
        $this->splitter = $splitter ?? new SplitService();
        $this->deposits = $deposits ?? new GroupDeposit();
    }

    /**
     * Paginated, filtered expenses for a group (with splits and permissions attached).
     *
     * @param array{q?: string, paid_by?: ?int, date_from?: string, date_to?: string} $filters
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
            $item['can_manage'] = $isAdmin || (int) $item['created_by'] === $actorId;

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
     * Load an expense for editing after verifying group ownership and permission.
     *
     * @return array{group: array<string, mixed>, expense: array<string, mixed>, members: array<int, array<string, mixed>>, participant_ids: array<int, int>}
     */
    public function getForEdit(int $groupId, int $expenseId, int $actorId): array
    {
        $context = $this->requireAuthorizedExpense($groupId, $expenseId, $actorId);
        $splits = $this->splits->forExpense($expenseId);

        return [
            'group'           => $context['group'],
            'expense'         => $context['expense'],
            'members'         => $this->members->activeMembers($groupId),
            'participant_ids' => array_map(static fn (array $s): int => (int) $s['user_id'], $splits),
        ];
    }

    /**
     * Create an expense and all its equal splits inside a single transaction.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(int $groupId, int $actorId, array $input): array
    {
        $context = $this->groupService->requireMember($groupId, $actorId);
        $currency = (string) ($context['group']['currency_code'] ?? 'USD');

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
            $currency
        ): array {
            $this->groups->lockRow($groupId);

            if ($validated['paid_by'] === null) {
                $pool = $this->deposits->poolSummary($groupId, null, true);
                if ($validated['amount_cents'] > $pool['available_cents']) {
                    $availableFormatted = Money::format($pool['available_cents'], $currency);
                    return self::fail(
                        "Insufficient Group Balance. Available pool balance is {$availableFormatted}.",
                        ['amount' => "Amount exceeds available Group Balance ({$availableFormatted}). You can ask an admin to record a deposit or choose an individual payer."]
                    );
                }
            }

            $expenseId = $this->expenses->create(
                $groupId,
                $validated['paid_by'],
                $validated['description'],
                $amountDecimal,
                $validated['expense_date'],
                $actorId
            );
            $this->splits->insertMany($expenseId, $shares);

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
     * Update an expense and recalculate its equal splits atomically.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(int $groupId, int $expenseId, int $actorId, array $input): array
    {
        $context = $this->requireAuthorizedExpense($groupId, $expenseId, $actorId);
        $currency = (string) ($context['group']['currency_code'] ?? 'USD');

        $validated = $this->validateAndVerifyMembers($groupId, $input);
        if ($validated['errors'] !== []) {
            return self::fail('Please fix the highlighted errors below.', $validated['errors']);
        }

        $shares = $this->splitter->splitEqually($validated['amount_cents'], $validated['participant_ids']);
        $amountDecimal = Money::toDecimal($validated['amount_cents']);

        $txResult = Database::transaction(function () use (
            $groupId,
            $expenseId,
            $validated,
            $amountDecimal,
            $shares,
            $currency
        ): array {
            $this->groups->lockRow($groupId);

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

            $this->expenses->update(
                $expenseId,
                $validated['paid_by'],
                $validated['description'],
                $amountDecimal,
                $validated['expense_date']
            );
            $this->splits->replaceForExpense($expenseId, $shares);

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
     * Delete an expense (and cascade its splits) when authorized.
     *
     * @return array<string, mixed>
     */
    public function delete(int $groupId, int $expenseId, int $actorId): array
    {
        $context = $this->requireAuthorizedExpense($groupId, $expenseId, $actorId);

        Database::transaction(function () use ($expenseId): void {
            $this->expenses->delete($expenseId);
        });

        return self::ok('Expense "' . $context['expense']['description'] . '" deleted.');
    }

    // ------------------------------------------------------------------
    // Internal validation & authorization helpers
    // ------------------------------------------------------------------

    /**
     * Verify membership, confirm the expense belongs to $groupId, and
     * confirm the actor is either a group admin or the expense creator.
     *
     * @return array{group: array<string, mixed>, membership: array<string, mixed>, expense: array<string, mixed>}
     */
    private function requireAuthorizedExpense(int $groupId, int $expenseId, int $actorId): array
    {
        $context = $this->groupService->requireMember($groupId, $actorId);
        $expense = $this->expenses->findById($expenseId);

        if ($expense === null || (int) $expense['group_id'] !== $groupId) {
            throw new HttpException(404, 'This expense could not be found.');
        }

        $isAdmin = $context['membership']['role'] === GroupMember::ROLE_ADMIN;
        $isCreator = (int) $expense['created_by'] === $actorId;

        if (!$isAdmin && !$isCreator) {
            throw new HttpException(403, 'You do not have permission to modify this expense.');
        }

        $context['expense'] = $expense;

        return $context;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{errors: array<string, string>, description: string, amount_cents: int, expense_date: string, paid_by: ?int, participant_ids: array<int, int>}
     */
    private function validateAndVerifyMembers(int $groupId, array $input): array
    {
        $parsed = Validator::validateExpense($input);
        $errors = $parsed['errors'];

        $activeMembers = $this->members->activeMembers($groupId);
        $activeIds = array_map(static fn (array $m): int => (int) $m['user_id'], $activeMembers);

        $paidBy = $parsed['paid_by'];
        if (!isset($errors['paid_by']) && $paidBy !== null && !in_array($paidBy, $activeIds, true)) {
            $errors['paid_by'] = 'The selected payer must be an active member of this group.';
        }

        $participantIds = $parsed['participant_ids'];
        if (!isset($errors['participants'])) {
            foreach ($participantIds as $pid) {
                if (!in_array($pid, $activeIds, true)) {
                    $errors['participants'] = 'All selected participants must be active members of this group.';
                    break;
                }
            }
        }

        return [
            'errors'          => $errors,
            'description'     => trim((string) ($input['description'] ?? '')),
            'amount_cents'    => (int) ($parsed['amount_cents'] ?? 0),
            'expense_date'    => trim((string) ($input['expense_date'] ?? '')),
            'paid_by'         => $paidBy,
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
