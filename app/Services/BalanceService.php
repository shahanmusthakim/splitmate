<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Helpers\Money;
use App\Models\GroupMember;
use App\Models\Settlement;
use LogicException;
use PDO;

/**
 * Dynamic, float-free group balance and pairwise debt calculation service.
 *
 * Balances are never stored as mutable columns. They are derived strictly
 * from `expenses`, `expense_splits`, and `confirmed` `settlements` in
 * integer cents so there is a single source of truth and exact zero-sum
 * conservation across every group.
 */
final class BalanceService
{
    private ?PDO $pdo;
    private GroupService $groupService;
    private GroupMember $members;

    public function __construct(
        ?PDO $pdo = null,
        ?GroupService $groupService = null,
        ?GroupMember $members = null
    ) {
        $this->pdo = $pdo;
        $this->members = $members ?? new GroupMember($pdo);
        $this->groupService = $groupService ?? new GroupService(null, $this->members);
    }

    private function db(): PDO
    {
        return $this->pdo ??= Database::connection();
    }

    private function lockClause(bool $forUpdate): string
    {
        if (!$forUpdate) {
            return '';
        }

        return $this->db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    }

    /**
     * Full balance summary for a group, verifying the viewer is an active member.
     *
     * Member net balance formula:
     *   net = (total_paid - total_share) + (settlements_paid - settlements_received)
     *   > 0 : should receive money
     *   < 0 : owes money
     *   = 0 : settled up
     *
     * @return array<string, mixed>
     */
    public function groupSummary(int $groupId, int $actorId): array
    {
        $context = $this->groupService->requireMember($groupId, $actorId);
        $activeMembers = $this->members->activeMembers($groupId);

        // Include all active members plus any former members with financial history
        // so the group's member balances always sum to exactly 0.
        $people = [];
        foreach ($activeMembers as $member) {
            $uid = (int) $member['user_id'];
            $people[$uid] = [
                'user_id'                    => $uid,
                'full_name'                  => (string) $member['full_name'],
                'active'                     => true,
                'deposits_cents'             => 0,
                'paid_cents'                 => 0,
                'share_cents'                => 0,
                'pool_share_cents'           => 0,
                'pool_balance_cents'         => 0,
                'settlements_paid_cents'     => 0,
                'settlements_received_cents' => 0,
                'net_cents'                  => 0,
            ];
        }

        $this->loadHistoricalNames($groupId, $people);

        $totalDepositsCents = 0;
        foreach ($this->fetchDeposits($groupId) as $deposit) {
            $uid = (int) $deposit['user_id'];
            $cents = Money::fromDecimalString((string) $deposit['amount']);
            $totalDepositsCents += $cents;
            if (isset($people[$uid])) {
                $people[$uid]['deposits_cents'] += $cents;
            }
        }

        $expenses = $this->fetchExpenses($groupId);
        $expensePayers = [];
        $poolExpenseIds = [];
        $totalPoolExpensesCents = 0;
        foreach ($expenses as $expense) {
            $expId = (int) $expense['id'];
            $cents = Money::fromDecimalString((string) $expense['amount']);
            if ($expense['paid_by'] === null) {
                $poolExpenseIds[$expId] = true;
                $totalPoolExpensesCents += $cents;
            } else {
                $payerId = (int) $expense['paid_by'];
                $expensePayers[$expId] = $payerId;
                if (isset($people[$payerId])) {
                    $people[$payerId]['paid_cents'] += $cents;
                }
            }
        }

        // Pairwise ledger tracks direct net obligations between ordered pairs [a][b]
        // from optional individually-paid expenses + confirmed settlements.
        $pairwise = [];

        foreach ($this->fetchSplits($groupId) as $split) {
            $expId = (int) $split['expense_id'];
            $participantId = (int) $split['user_id'];
            $shareCents = Money::fromDecimalString((string) $split['amount']);

            if (isset($people[$participantId])) {
                $people[$participantId]['share_cents'] += $shareCents;
                if (isset($poolExpenseIds[$expId])) {
                    $people[$participantId]['pool_share_cents'] += $shareCents;
                }
            }

            $payerId = $expensePayers[$expId] ?? null;
            if ($payerId !== null && $payerId !== $participantId) {
                $pairwise[$participantId][$payerId] = ($pairwise[$participantId][$payerId] ?? 0) + $shareCents;
            }
        }

        foreach ($this->fetchConfirmedSettlements($groupId) as $settlement) {
            $paidBy = (int) $settlement['paid_by'];
            $paidTo = (int) $settlement['paid_to'];
            $cents = Money::fromDecimalString((string) $settlement['amount']);

            if (isset($people[$paidBy])) {
                $people[$paidBy]['settlements_paid_cents'] += $cents;
            }
            if (isset($people[$paidTo])) {
                $people[$paidTo]['settlements_received_cents'] += $cents;
            }

            // Paying off debt reduces what $paidBy owes $paidTo.
            $pairwise[$paidBy][$paidTo] = ($pairwise[$paidBy][$paidTo] ?? 0) - $cents;
        }

        $groupBalanceCents = $totalDepositsCents - $totalPoolExpensesCents;
        $netSum = 0;
        foreach ($people as &$person) {
            $person['pool_balance_cents'] = $person['deposits_cents'] - $person['pool_share_cents'];
            $person['net_cents'] =
                ($person['deposits_cents'] + $person['paid_cents'] - $person['share_cents'])
                + ($person['settlements_paid_cents'] - $person['settlements_received_cents']);
            $netSum += $person['net_cents'];
        }
        unset($person);

        if ($netSum !== $groupBalanceCents) {
            throw new LogicException(
                "Group {$groupId} balance conservation violated (member net sum {$netSum} != pool {$groupBalanceCents})."
            );
        }

        $pairwiseDebts = $this->buildPairwiseDebts($people, $pairwise);

        $userOwes = array_values(array_filter(
            $pairwiseDebts,
            static fn (array $d): bool => $d['from_user_id'] === $actorId && !empty($people[$d['to_user_id']]['active'])
        ));
        $owedToUser = array_values(array_filter(
            $pairwiseDebts,
            static fn (array $d): bool => $d['to_user_id'] === $actorId
        ));

        return [
            'group'                           => $context['group'],
            'group_balance_cents'             => $groupBalanceCents,
            'total_deposits_cents'            => $totalDepositsCents,
            'total_pool_expenses_cents'       => $totalPoolExpensesCents,
            'current_user_pool_balance_cents' => $people[$actorId]['pool_balance_cents'] ?? 0,
            'members'                         => array_values($people),
            'pairwise_debts'                  => $pairwiseDebts,
            'user_owes'                       => $userOwes,
            'owed_to_user'                    => $owedToUser,
            'current_user_net_cents'          => $people[$actorId]['net_cents'] ?? 0,
            'net_sum_cents'                   => $netSum,
        ];
    }

    /**
     * Exact net amount (in cents) that $debtorId currently owes $creditorId in $groupId.
     * Returns <= 0 if $debtorId owes nothing to $creditorId.
     *
     * When $forUpdate = true inside an active MySQL transaction, relevant
     * expense_splits and confirmed settlement rows are locked with FOR UPDATE.
     */
    public function pairwiseOwedCents(int $groupId, int $debtorId, int $creditorId, bool $forUpdate = false): int
    {
        if ($debtorId === $creditorId) {
            return 0;
        }

        $lock = $this->lockClause($forUpdate);

        // 1. Direct individual expense splits between these two members in this group.
        $splitStmt = $this->db()->prepare(
            "SELECT e.paid_by, es.user_id, es.amount
             FROM expense_splits es
             INNER JOIN expenses e ON e.id = es.expense_id
             WHERE e.group_id = :group_id
               AND e.status = 'active'
               AND e.paid_by IS NOT NULL
               AND (
                   (e.paid_by = :creditor_a AND es.user_id = :debtor_a)
                   OR
                   (e.paid_by = :debtor_b AND es.user_id = :creditor_b)
               ){$lock}"
        );
        $splitStmt->execute([
            'group_id'   => $groupId,
            'creditor_a' => $creditorId,
            'debtor_a'   => $debtorId,
            'debtor_b'   => $debtorId,
            'creditor_b' => $creditorId,
        ]);

        $debtorSplitsOnCreditor = 0;
        $creditorSplitsOnDebtor = 0;
        foreach ($splitStmt->fetchAll() as $row) {
            $cents = Money::fromDecimalString((string) $row['amount']);
            if ((int) $row['paid_by'] === $creditorId && (int) $row['user_id'] === $debtorId) {
                $debtorSplitsOnCreditor += $cents;
            } elseif ((int) $row['paid_by'] === $debtorId && (int) $row['user_id'] === $creditorId) {
                $creditorSplitsOnDebtor += $cents;
            }
        }

        // 2. Confirmed settlements between these two members in this group.
        $settleStmt = $this->db()->prepare(
            "SELECT paid_by, paid_to, amount
             FROM settlements
             WHERE group_id = :group_id
               AND status = :status
               AND (
                   (paid_by = :debtor_a AND paid_to = :creditor_a)
                   OR
                   (paid_by = :creditor_b AND paid_to = :debtor_b)
               ){$lock}"
        );
        $settleStmt->execute([
            'group_id'   => $groupId,
            'status'     => Settlement::STATUS_CONFIRMED,
            'debtor_a'   => $debtorId,
            'creditor_a' => $creditorId,
            'creditor_b' => $creditorId,
            'debtor_b'   => $debtorId,
        ]);

        $settledDebtorToCreditor = 0;
        $settledCreditorToDebtor = 0;
        foreach ($settleStmt->fetchAll() as $row) {
            $cents = Money::fromDecimalString((string) $row['amount']);
            if ((int) $row['paid_by'] === $debtorId && (int) $row['paid_to'] === $creditorId) {
                $settledDebtorToCreditor += $cents;
            } elseif ((int) $row['paid_by'] === $creditorId && (int) $row['paid_to'] === $debtorId) {
                $settledCreditorToDebtor += $cents;
            }
        }

        return ($debtorSplitsOnCreditor - $creditorSplitsOnDebtor)
            - ($settledDebtorToCreditor - $settledCreditorToDebtor);
    }

    // ------------------------------------------------------------------
    // Internal loaders
    // ------------------------------------------------------------------

    /** @return array<int, array<string, mixed>> */
    private function fetchDeposits(int $groupId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT user_id, amount FROM group_deposits WHERE group_id = :group_id AND status = 'active'"
        );
        $stmt->execute(['group_id' => $groupId]);

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    private function fetchExpenses(int $groupId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT id, paid_by, amount FROM expenses WHERE group_id = :group_id AND status = 'active'"
        );
        $stmt->execute(['group_id' => $groupId]);

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    private function fetchSplits(int $groupId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT es.expense_id, es.user_id, es.amount
             FROM expense_splits es
             INNER JOIN expenses e ON e.id = es.expense_id
             WHERE e.group_id = :group_id AND e.status = 'active'"
        );
        $stmt->execute(['group_id' => $groupId]);

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    private function fetchConfirmedSettlements(int $groupId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT paid_by, paid_to, amount
             FROM settlements
             WHERE group_id = :group_id AND status = :status'
        );
        $stmt->execute([
            'group_id' => $groupId,
            'status'   => Settlement::STATUS_CONFIRMED,
        ]);

        return $stmt->fetchAll();
    }

    /**
     * Include inactive members who appear in historical group transactions
     * so net balances remain complete and zero-sum.
     *
     * @param array<int, array<string, mixed>> $people
     */
    private function loadHistoricalNames(int $groupId, array &$people): void
    {
        $stmt = $this->db()->prepare(
            'SELECT u.id AS user_id, u.full_name
             FROM group_members gm
             INNER JOIN users u ON u.id = gm.user_id
             WHERE gm.group_id = :group_id'
        );
        $stmt->execute(['group_id' => $groupId]);

        foreach ($stmt->fetchAll() as $row) {
            $uid = (int) $row['user_id'];
            if (!isset($people[$uid])) {
                $people[$uid] = [
                    'user_id'                    => $uid,
                    'full_name'                  => (string) $row['full_name'],
                    'active'                     => false,
                    'deposits_cents'             => 0,
                    'paid_cents'                 => 0,
                    'share_cents'                => 0,
                    'pool_share_cents'           => 0,
                    'pool_balance_cents'         => 0,
                    'settlements_paid_cents'     => 0,
                    'settlements_received_cents' => 0,
                    'net_cents'                  => 0,
                ];
            }
        }
    }

    /**
     * Collapse opposing pairwise directions (A->B minus B->A) into clean positive obligations.
     *
     * @param array<int, array<string, mixed>> $people
     * @param array<int, array<int, int>> $pairwise
     * @return array<int, array<string, mixed>>
     */
    private function buildPairwiseDebts(array $people, array $pairwise): array
    {
        $ids = array_keys($people);
        sort($ids);
        $debts = [];

        $count = count($ids);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $a = $ids[$i];
                $b = $ids[$j];

                $netAtoB = ($pairwise[$a][$b] ?? 0) - ($pairwise[$b][$a] ?? 0);
                if ($netAtoB > 0) {
                    $debts[] = [
                        'from_user_id' => $a,
                        'from_name'    => $people[$a]['full_name'],
                        'to_user_id'   => $b,
                        'to_name'      => $people[$b]['full_name'],
                        'amount_cents' => $netAtoB,
                    ];
                } elseif ($netAtoB < 0) {
                    $debts[] = [
                        'from_user_id' => $b,
                        'from_name'    => $people[$b]['full_name'],
                        'to_user_id'   => $a,
                        'to_name'      => $people[$a]['full_name'],
                        'amount_cents' => -$netAtoB,
                    ];
                }
            }
        }

        return $debts;
    }
}
