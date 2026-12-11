<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Helpers\Money;
use App\Models\GroupMember;
use LogicException;
use PDO;

/**
 * Dynamic, float-free group balance and pairwise debt calculation service.
 *
 * Balances are never stored as mutable columns. They are derived strictly
 * from active `group_deposits`, `expenses`, and `expense_splits` in integer
 * cents. Shared Group Balance follows:
 *   Current Balance = Total Deposits - Total Group Expenses
 * Individual expenses/fines remain separate and do not alter group balance.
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

    /**
     * Full balance summary for a group, verifying the viewer is an active member.
     *
     * Member net balance formula:
     *   net = deposits_cents + paid_cents - share_cents
     *   > 0 : positive contribution / owed from direct expenses
     *   < 0 : net shortfall / owes member or pool
     *   = 0 : balanced
     *
     * @return array<string, mixed>
     */
    public function groupSummary(int $groupId, int $actorId): array
    {
        $context = $this->groupService->requireMember($groupId, $actorId);
        $activeMembers = $this->members->activeMembers($groupId);

        // Include all active members plus any former members with financial history
        // so the group's member balances always sum to the available pool balance.
        $people = [];
        foreach ($activeMembers as $member) {
            $uid = (int) $member['user_id'];
            $people[$uid] = [
                'user_id'            => $uid,
                'full_name'          => (string) $member['full_name'],
                'active'             => true,
                'deposits_cents'     => 0,
                'paid_cents'         => 0,
                'share_cents'        => 0,
                'pool_share_cents'   => 0,
                'pool_balance_cents' => 0,
                'net_cents'          => 0,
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
        $totalGroupExpensesCents = 0;
        $totalPoolExpensesCents = 0;
        foreach ($expenses as $expense) {
            $expId = (int) $expense['id'];
            $cents = Money::fromDecimalString((string) $expense['amount']);
            $totalGroupExpensesCents += $cents;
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

        // Pairwise ledger tracks direct obligations from optional individually-paid expenses.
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

        $currentGroupBalanceCents = $totalDepositsCents - $totalGroupExpensesCents;
        $poolBalanceCents = $totalDepositsCents - $totalPoolExpensesCents;
        $netSum = 0;
        foreach ($people as &$person) {
            $person['pool_balance_cents'] = $person['deposits_cents'] - $person['pool_share_cents'];
            $person['net_cents'] = $person['deposits_cents'] + $person['paid_cents'] - $person['share_cents'];
            $netSum += $person['net_cents'];
        }
        unset($person);

        if ($netSum !== $poolBalanceCents) {
            throw new LogicException(
                "Group {$groupId} balance conservation violated (member net sum {$netSum} != pool {$poolBalanceCents})."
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
            'current_group_balance_cents'     => $currentGroupBalanceCents,
            'group_balance_cents'             => $poolBalanceCents,
            'total_deposits_cents'            => $totalDepositsCents,
            'total_group_expenses_cents'      => $totalGroupExpensesCents,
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

    /**
     * Include inactive members who appear in historical group transactions
     * so net balances remain accurate.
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
                    'user_id'            => $uid,
                    'full_name'          => (string) $row['full_name'],
                    'active'             => false,
                    'deposits_cents'     => 0,
                    'paid_cents'         => 0,
                    'share_cents'        => 0,
                    'pool_share_cents'   => 0,
                    'pool_balance_cents' => 0,
                    'net_cents'          => 0,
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
