<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Helpers\Money;
use App\Helpers\Validator;
use App\Models\Group;
use App\Models\GroupDeposit;
use App\Models\GroupMember;

/**
 * Manages admin-recorded member deposits into each group's shared pool balance.
 *
 * Security & correctness invariants:
 *  - Viewing pool balance & deposit history: any active group member.
 *  - Recording or deleting deposits: Group Admin ONLY (403 for non-admin members).
 *  - Target member must be an active member of the target group.
 *  - Deleting a deposit is rejected if it would cause the Group Balance to go negative.
 */
final class DepositService
{
    private GroupDeposit $deposits;
    private Group $groups;
    private GroupMember $members;
    private GroupService $groupService;

    public function __construct(
        ?GroupDeposit $deposits = null,
        ?Group $groups = null,
        ?GroupMember $members = null,
        ?GroupService $groupService = null
    ) {
        $this->deposits = $deposits ?? new GroupDeposit();
        $this->groups = $groups ?? new Group();
        $this->members = $members ?? new GroupMember();
        $this->groupService = $groupService ?? new GroupService($this->groups, $this->members);
    }

    /**
     * List deposits and pool summary for a group (any active member).
     *
     * @return array{items: array<int, array<string, mixed>>, summary: array{total_deposits_cents: int, total_pool_expenses_cents: int, available_cents: int}}
     */
    public function forGroup(int $groupId, int $actorId): array
    {
        $this->groupService->requireMember($groupId, $actorId);

        $items = $this->deposits->listForGroup($groupId);
        foreach ($items as &$item) {
            $item['amount_cents'] = Money::fromDecimalString((string) $item['amount']);
        }
        unset($item);

        return [
            'items'   => $items,
            'summary' => $this->deposits->poolSummary($groupId),
        ];
    }

    /**
     * Record a member deposit into the group balance (Group Admin ONLY).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(int $groupId, int $actorId, array $input): array
    {
        $context = $this->groupService->requireAdmin($groupId, $actorId);
        $currency = (string) ($context['group']['currency_code'] ?? 'USD');

        $validated = Validator::validateDeposit($input);
        $errors = $validated['errors'];
        $targetUserId = $validated['user_id'] ?? 0;

        if (!isset($errors['user_id'])) {
            $membership = $this->members->find($groupId, $targetUserId);
            if ($membership === null || $membership['status'] !== 'active') {
                $errors['user_id'] = 'Deposits can only be recorded for active members of this group.';
            }
        }

        if ($errors !== []) {
            return self::fail('Please fix the highlighted errors below.', $errors);
        }

        $amountCents = (int) $validated['amount_cents'];
        $depositDate = $validated['deposit_date'];
        $note = $validated['note'];

        $tx = Database::transaction(function () use (
            $groupId,
            $targetUserId,
            $amountCents,
            $note,
            $depositDate,
            $actorId
        ): array {
            $this->groups->lockRow($groupId);

            $depositId = $this->deposits->create(
                $groupId,
                $targetUserId,
                Money::toDecimal($amountCents),
                $note,
                $depositDate,
                $actorId
            );

            return [
                'deposit_id' => $depositId,
                'summary'    => $this->deposits->poolSummary($groupId),
            ];
        });

        return self::ok('Deposit of ' . Money::format($amountCents, $currency) . ' added to Group Balance.', [
            'deposit_id'         => $tx['deposit_id'],
            'pool_balance_cents' => $tx['summary']['available_cents'],
        ]);
    }

    /**
     * Delete a deposit if removing it does not overdraw already-spent Group Balance (Group Admin ONLY).
     *
     * @return array<string, mixed>
     */
    public function delete(int $groupId, int $depositId, int $actorId): array
    {
        $context = $this->groupService->requireAdmin($groupId, $actorId);
        $currency = (string) ($context['group']['currency_code'] ?? 'USD');

        $deposit = $this->deposits->findById($depositId);
        if ($deposit === null || (int) $deposit['group_id'] !== $groupId) {
            throw new HttpException(404, 'This deposit record could not be found.');
        }

        $depositCents = Money::fromDecimalString((string) $deposit['amount']);

        $result = Database::transaction(function () use ($groupId, $depositId, $depositCents, $currency): array {
            $this->groups->lockRow($groupId);

            $summary = $this->deposits->poolSummary($groupId, null, true);
            $afterCents = $summary['available_cents'] - $depositCents;
            if ($afterCents < 0) {
                $needed = Money::format(abs($afterCents), $currency);
                return self::fail(
                    "Cannot delete this deposit because {$needed} of it has already been spent by group expenses."
                );
            }

            $this->deposits->delete($depositId);

            return self::ok('Deposit removed and Group Balance updated.');
        });

        return $result;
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
