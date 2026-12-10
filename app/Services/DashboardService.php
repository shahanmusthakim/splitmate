<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Helpers\Money;
use App\Models\Group;
use App\Models\Settlement;
use DateTimeImmutable;
use PDO;

/**
 * Computes real-time dashboard analytics strictly from persisted records
 * in groups where the current user is an active member.
 *
 * Uses constant-count prepared SQL queries and integer-cent arithmetic
 * matching BalanceService's exact pairwise rules without altering it.
 */
final class DashboardService
{
    private ?PDO $pdo;
    private Group $groups;

    public function __construct(?PDO $pdo = null, ?Group $groups = null)
    {
        $this->pdo = $pdo;
        $this->groups = $groups ?? new Group($pdo);
    }

    private function db(): PDO
    {
        return $this->pdo ??= Database::connection();
    }

    /**
     * Build the full dashboard analytics payload for $userId.
     *
     * @return array<string, mixed>
     */
    public function summary(int $userId, int $months = 6, ?DateTimeImmutable $referenceDate = null): array
    {
        $months = in_array($months, [6, 12], true) ? $months : 6;
        $now = $referenceDate ?? new DateTimeImmutable('today');

        $activeGroups = $this->groups->listForUser($userId);
        $groupIds = array_map(static fn (array $g): int => (int) $g['id'], $activeGroups);
        $primaryCurrency = $activeGroups[0]['currency_code'] ?? 'USD';

        $monthlyKeys = $this->buildMonthKeys($now, $months);
        $monthlySeries = [];
        foreach ($monthlyKeys as $ym => $label) {
            $monthlySeries[$ym] = [
                'month'        => $ym,
                'label'        => $label,
                'share_cents'  => 0,
                'paid_cents'   => 0,
            ];
        }

        if ($groupIds === []) {
            return [
                'stats' => [
                    'total_groups'            => 0,
                    'total_paid_cents'        => 0,
                    'total_paid_formatted'    => Money::format(0, $primaryCurrency),
                    'you_owe_cents'           => 0,
                    'you_owe_formatted'       => Money::format(0, $primaryCurrency),
                    'owed_to_you_cents'       => 0,
                    'owed_to_you_formatted'   => Money::format(0, $primaryCurrency),
                    'currency_code'           => $primaryCurrency,
                ],
                'balances'           => [],
                'monthly_chart'      => array_values($monthlySeries),
                'group_chart'        => [],
                'recent_expenses'    => [],
                'recent_settlements' => [],
            ];
        }

        $groupMeta = [];
        foreach ($activeGroups as $g) {
            $gid = (int) $g['id'];
            $groupMeta[$gid] = [
                'group_id'           => $gid,
                'group_name'         => (string) $g['name'],
                'currency_code'      => (string) $g['currency_code'],
                'total_spent_cents'  => 0,
                'user_share_cents'   => 0,
                'user_paid_cents'    => 0,
                'deposits_cents'     => 0,
                'pool_balance_cents' => 0,
            ];
        }

        $activeMembersByGroup = $this->fetchActiveMembersByGroup($groupIds);
        $memberNames = $this->fetchMemberNames($groupIds);

        // 0. Process deposits into group pool balances
        $totalPaidCents = 0;
        $poolNetByGroup = []; // [group_id => [user_id => net pool contribution minus pool shares]]
        foreach ($this->fetchGroupDeposits($groupIds) as $dep) {
            $gid = (int) $dep['group_id'];
            $uid = (int) $dep['user_id'];
            $cents = Money::fromDecimalString((string) $dep['amount']);
            $ym = substr((string) $dep['deposit_date'], 0, 7);

            $groupMeta[$gid]['deposits_cents'] += $cents;
            $groupMeta[$gid]['pool_balance_cents'] += $cents;
            $poolNetByGroup[$gid][$uid] = ($poolNetByGroup[$gid][$uid] ?? 0) + $cents;

            if ($uid === $userId) {
                $totalPaidCents += $cents;
                $groupMeta[$gid]['user_paid_cents'] += $cents;
                if (isset($monthlySeries[$ym])) {
                    $monthlySeries[$ym]['paid_cents'] += $cents;
                }
            }
        }

        // 1. Process expenses in user's active groups
        $expensePayers = []; // [expense_id => ['group_id' => int, 'paid_by' => int]]
        $poolExpenseIds = []; // [expense_id => int group_id]
        foreach ($this->fetchGroupExpenses($groupIds) as $exp) {
            $expId = (int) $exp['id'];
            $gid = (int) $exp['group_id'];
            $cents = Money::fromDecimalString((string) $exp['amount']);
            $ym = substr((string) $exp['expense_date'], 0, 7);

            $groupMeta[$gid]['total_spent_cents'] += $cents;

            if ($exp['paid_by'] === null) {
                $poolExpenseIds[$expId] = $gid;
                $groupMeta[$gid]['pool_balance_cents'] -= $cents;
                continue;
            }

            $payerId = (int) $exp['paid_by'];
            $expensePayers[$expId] = ['group_id' => $gid, 'paid_by' => $payerId];

            if ($payerId === $userId) {
                $totalPaidCents += $cents;
                $groupMeta[$gid]['user_paid_cents'] += $cents;
                if (isset($monthlySeries[$ym])) {
                    $monthlySeries[$ym]['paid_cents'] += $cents;
                }
            }
        }

        // 2. Process splits: track monthly shares, group shares, pool usage, and direct pairwise debts
        $pairwiseByGroup = []; // [group_id => [a => [b => cents]]]
        foreach ($this->fetchGroupSplits($groupIds) as $split) {
            $expId = (int) $split['expense_id'];
            $participantId = (int) $split['user_id'];
            $shareCents = Money::fromDecimalString((string) $split['amount']);
            $ym = substr((string) $split['expense_date'], 0, 7);

            if (isset($poolExpenseIds[$expId])) {
                $gid = $poolExpenseIds[$expId];
                $poolNetByGroup[$gid][$participantId] = ($poolNetByGroup[$gid][$participantId] ?? 0) - $shareCents;

                if ($participantId === $userId) {
                    $groupMeta[$gid]['user_share_cents'] += $shareCents;
                    if (isset($monthlySeries[$ym])) {
                        $monthlySeries[$ym]['share_cents'] += $shareCents;
                    }
                }
                continue;
            }

            if (!isset($expensePayers[$expId])) {
                continue;
            }
            $gid = $expensePayers[$expId]['group_id'];
            $payerId = $expensePayers[$expId]['paid_by'];

            if ($participantId === $userId) {
                $groupMeta[$gid]['user_share_cents'] += $shareCents;
                if (isset($monthlySeries[$ym])) {
                    $monthlySeries[$ym]['share_cents'] += $shareCents;
                }
            }

            if ($payerId !== $participantId) {
                $pairwiseByGroup[$gid][$participantId][$payerId] =
                    ($pairwiseByGroup[$gid][$participantId][$payerId] ?? 0) + $shareCents;
            }
        }

        // 3. Process confirmed settlements only
        foreach ($this->fetchConfirmedGroupSettlements($groupIds) as $settlement) {
            $gid = (int) $settlement['group_id'];
            $paidBy = (int) $settlement['paid_by'];
            $paidTo = (int) $settlement['paid_to'];
            $cents = Money::fromDecimalString((string) $settlement['amount']);

            $pairwiseByGroup[$gid][$paidBy][$paidTo] =
                ($pairwiseByGroup[$gid][$paidBy][$paidTo] ?? 0) - $cents;
        }

        // 4. Collapse pairwise balances per group matching BalanceService::groupSummary rules
        $youOweCents = 0;
        $owedToYouCents = 0;
        $balanceItems = [];

        foreach ($groupIds as $gid) {
            $matrix = $pairwiseByGroup[$gid] ?? [];
            $counterparties = [];
            foreach ($matrix as $a => $targets) {
                if ($a === $userId) {
                    foreach ($targets as $b => $val) {
                        $counterparties[$b] = true;
                    }
                } elseif (isset($targets[$userId])) {
                    $counterparties[$a] = true;
                }
            }

            foreach (array_keys($counterparties) as $otherId) {
                if ($otherId === $userId) {
                    continue;
                }
                $netOwedByUser = ($matrix[$userId][$otherId] ?? 0) - ($matrix[$otherId][$userId] ?? 0);
                $otherIsActive = !empty($activeMembersByGroup[$gid][$otherId]);

                if ($netOwedByUser > 0 && $otherIsActive) {
                    $youOweCents += $netOwedByUser;
                    $balanceItems[] = [
                        'group_id'         => $gid,
                        'group_name'       => $groupMeta[$gid]['group_name'],
                        'currency_code'    => $groupMeta[$gid]['currency_code'],
                        'other_user_id'    => $otherId,
                        'other_name'       => $memberNames[$otherId] ?? 'Former member',
                        'direction'        => 'you_owe',
                        'amount_cents'     => $netOwedByUser,
                        'amount_formatted' => Money::format($netOwedByUser, $groupMeta[$gid]['currency_code']),
                    ];
                } elseif ($netOwedByUser < 0) {
                    $owedAmount = -$netOwedByUser;
                    $owedToYouCents += $owedAmount;
                    $balanceItems[] = [
                        'group_id'         => $gid,
                        'group_name'       => $groupMeta[$gid]['group_name'],
                        'currency_code'    => $groupMeta[$gid]['currency_code'],
                        'other_user_id'    => $otherId,
                        'other_name'       => $memberNames[$otherId] ?? 'Former member',
                        'direction'        => 'owed_to_you',
                        'amount_cents'     => $owedAmount,
                        'amount_formatted' => Money::format($owedAmount, $groupMeta[$gid]['currency_code']),
                    ];
                }
            }

            $myPoolNet = $poolNetByGroup[$gid][$userId] ?? 0;
            if ($myPoolNet < 0) {
                $owedPool = -$myPoolNet;
                $youOweCents += $owedPool;
                $balanceItems[] = [
                    'group_id'         => $gid,
                    'group_name'       => $groupMeta[$gid]['group_name'],
                    'currency_code'    => $groupMeta[$gid]['currency_code'],
                    'other_user_id'    => 0,
                    'other_name'       => 'Group Balance',
                    'direction'        => 'you_owe',
                    'is_pool'          => true,
                    'amount_cents'     => $owedPool,
                    'amount_formatted' => Money::format($owedPool, $groupMeta[$gid]['currency_code']),
                ];
            }
        }

        usort($balanceItems, static fn (array $a, array $b): int => $b['amount_cents'] <=> $a['amount_cents']);

        // 5. Group-wise spending chart (sorted highest spending first)
        $groupChart = array_values($groupMeta);
        usort($groupChart, static fn (array $a, array $b): int => $b['total_spent_cents'] <=> $a['total_spent_cents']);
        foreach ($groupChart as &$gc) {
            $gc['total_spent_decimal'] = Money::toDecimal($gc['total_spent_cents']);
            $gc['user_share_decimal'] = Money::toDecimal($gc['user_share_cents']);
            $gc['total_spent_formatted'] = Money::format($gc['total_spent_cents'], $gc['currency_code']);
        }
        unset($gc);

        // 6. Format monthly chart decimals
        $monthlyChart = [];
        foreach ($monthlySeries as $entry) {
            $entry['share_decimal'] = Money::toDecimal($entry['share_cents']);
            $entry['paid_decimal'] = Money::toDecimal($entry['paid_cents']);
            $monthlyChart[] = $entry;
        }

        return [
            'stats' => [
                'total_groups'            => count($activeGroups),
                'total_paid_cents'        => $totalPaidCents,
                'total_paid_formatted'    => Money::format($totalPaidCents, $primaryCurrency),
                'you_owe_cents'           => $youOweCents,
                'you_owe_formatted'       => Money::format($youOweCents, $primaryCurrency),
                'owed_to_you_cents'       => $owedToYouCents,
                'owed_to_you_formatted'   => Money::format($owedToYouCents, $primaryCurrency),
                'currency_code'           => $primaryCurrency,
            ],
            'balances'           => $balanceItems,
            'monthly_chart'      => $monthlyChart,
            'group_chart'        => $groupChart,
            'recent_expenses'    => $this->fetchRecentExpenses($groupIds, $userId, 5),
            'recent_settlements' => $this->fetchRecentSettlements($groupIds, $userId, 5),
        ];
    }

    // ------------------------------------------------------------------
    // Efficient prepared SQL queries (scoped strictly to user's active groups)
    // ------------------------------------------------------------------

    /** @return array<string, string> Map of ['YYYY-MM' => 'M Y'] */
    private function buildMonthKeys(DateTimeImmutable $now, int $months): array
    {
        $firstOfThisMonth = $now->modify('first day of this month');
        $keys = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $dt = $firstOfThisMonth->modify("-{$i} months");
            $keys[$dt->format('Y-m')] = $dt->format('M Y');
        }

        return $keys;
    }

    /**
     * @param array<int, int> $groupIds
     * @return array<int, array<int, bool>> [group_id => [user_id => true]]
     */
    private function fetchActiveMembersByGroup(array $groupIds): array
    {
        $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
        $stmt = $this->db()->prepare(
            "SELECT group_id, user_id
             FROM group_members
             WHERE group_id IN ({$placeholders}) AND status = 'active'"
        );
        $stmt->execute($groupIds);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int) $row['group_id']][(int) $row['user_id']] = true;
        }

        return $map;
    }

    /**
     * Load display names only (never emails or password hashes) for users in shared groups.
     *
     * @param array<int, int> $groupIds
     * @return array<int, string>
     */
    private function fetchMemberNames(array $groupIds): array
    {
        $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
        $stmt = $this->db()->prepare(
            "SELECT DISTINCT u.id, u.full_name
             FROM group_members gm
             INNER JOIN users u ON u.id = gm.user_id
             WHERE gm.group_id IN ({$placeholders})"
        );
        $stmt->execute($groupIds);

        $names = [];
        foreach ($stmt->fetchAll() as $row) {
            $names[(int) $row['id']] = (string) $row['full_name'];
        }

        return $names;
    }

    /**
     * @param array<int, int> $groupIds
     * @return array<int, array<string, mixed>>
     */
    private function fetchGroupDeposits(array $groupIds): array
    {
        $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
        $stmt = $this->db()->prepare(
            "SELECT group_id, user_id, amount, deposit_date
             FROM group_deposits
             WHERE group_id IN ({$placeholders})"
        );
        $stmt->execute($groupIds);

        return $stmt->fetchAll();
    }

    /**
     * @param array<int, int> $groupIds
     * @return array<int, array<string, mixed>>
     */
    private function fetchGroupExpenses(array $groupIds): array
    {
        $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
        $stmt = $this->db()->prepare(
            "SELECT id, group_id, paid_by, amount, expense_date
             FROM expenses
             WHERE group_id IN ({$placeholders})"
        );
        $stmt->execute($groupIds);

        return $stmt->fetchAll();
    }

    /**
     * @param array<int, int> $groupIds
     * @return array<int, array<string, mixed>>
     */
    private function fetchGroupSplits(array $groupIds): array
    {
        $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
        $stmt = $this->db()->prepare(
            "SELECT es.expense_id, es.user_id, es.amount, e.expense_date
             FROM expense_splits es
             INNER JOIN expenses e ON e.id = es.expense_id
             WHERE e.group_id IN ({$placeholders})"
        );
        $stmt->execute($groupIds);

        return $stmt->fetchAll();
    }

    /**
     * @param array<int, int> $groupIds
     * @return array<int, array<string, mixed>>
     */
    private function fetchConfirmedGroupSettlements(array $groupIds): array
    {
        $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
        $params = $groupIds;
        $params[] = Settlement::STATUS_CONFIRMED;

        $stmt = $this->db()->prepare(
            "SELECT group_id, paid_by, paid_to, amount
             FROM settlements
             WHERE group_id IN ({$placeholders}) AND status = ?"
        );
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * @param array<int, int> $groupIds
     * @return array<int, array<string, mixed>>
     */
    private function fetchRecentExpenses(array $groupIds, int $userId, int $limit): array
    {
        $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
        $stmt = $this->db()->prepare(
            "SELECT e.id, e.group_id, e.paid_by, e.description, e.amount, e.expense_date,
                    g.name AS group_name, g.currency_code,
                    COALESCE(payer.full_name, 'Group Balance') AS paid_by_name,
                    my_split.amount AS my_share_amount
             FROM expenses e
             INNER JOIN `groups` g ON g.id = e.group_id
             LEFT JOIN users payer ON payer.id = e.paid_by
             LEFT JOIN expense_splits my_split
                    ON my_split.expense_id = e.id AND my_split.user_id = ?
             WHERE e.group_id IN ({$placeholders})
             ORDER BY e.expense_date DESC, e.id DESC
             LIMIT ?"
        );

        $bindIdx = 1;
        $stmt->bindValue($bindIdx++, $userId, PDO::PARAM_INT);
        foreach ($groupIds as $gid) {
            $stmt->bindValue($bindIdx++, $gid, PDO::PARAM_INT);
        }
        $stmt->bindValue($bindIdx, $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $amtCents = Money::fromDecimalString((string) $row['amount']);
            $shareCents = $row['my_share_amount'] !== null
                ? Money::fromDecimalString((string) $row['my_share_amount'])
                : null;
            $currency = (string) $row['currency_code'];
            $paidBy = $row['paid_by'] !== null ? (int) $row['paid_by'] : null;

            $rows[] = [
                'id'                   => (int) $row['id'],
                'group_id'             => (int) $row['group_id'],
                'group_name'           => (string) $row['group_name'],
                'description'          => (string) $row['description'],
                'expense_date'         => (string) $row['expense_date'],
                'date_formatted'       => date('M j, Y', strtotime((string) $row['expense_date']) ?: 0),
                'paid_by'              => $paidBy,
                'paid_by_me'           => $paidBy !== null && $paidBy === $userId,
                'is_pool_expense'      => $paidBy === null,
                'paid_by_name'         => $paidBy === null ? 'Group Balance' : (string) $row['paid_by_name'],
                'amount_cents'         => $amtCents,
                'amount_formatted'     => Money::format($amtCents, $currency),
                'user_share_cents'     => $shareCents,
                'user_share_formatted' => $shareCents !== null ? Money::format($shareCents, $currency) : null,
            ];
        }

        return $rows;
    }

    /**
     * @param array<int, int> $groupIds
     * @return array<int, array<string, mixed>>
     */
    private function fetchRecentSettlements(array $groupIds, int $userId, int $limit): array
    {
        $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
        $stmt = $this->db()->prepare(
            "SELECT s.id, s.group_id, s.paid_by, s.paid_to, s.amount, s.settlement_date, s.status,
                    g.name AS group_name, g.currency_code,
                    sender.full_name AS paid_by_name,
                    receiver.full_name AS paid_to_name
             FROM settlements s
             INNER JOIN `groups` g ON g.id = s.group_id
             INNER JOIN users sender ON sender.id = s.paid_by
             INNER JOIN users receiver ON receiver.id = s.paid_to
             WHERE s.group_id IN ({$placeholders})
             ORDER BY s.settlement_date DESC, s.id DESC
             LIMIT ?"
        );

        $bindIdx = 1;
        foreach ($groupIds as $gid) {
            $stmt->bindValue($bindIdx++, $gid, PDO::PARAM_INT);
        }
        $stmt->bindValue($bindIdx, $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $cents = Money::fromDecimalString((string) $row['amount']);
            $currency = (string) $row['currency_code'];

            $rows[] = [
                'id'               => (int) $row['id'],
                'group_id'         => (int) $row['group_id'],
                'group_name'       => (string) $row['group_name'],
                'paid_by'          => (int) $row['paid_by'],
                'paid_to'          => (int) $row['paid_to'],
                'paid_by_me'       => (int) $row['paid_by'] === $userId,
                'paid_to_me'       => (int) $row['paid_to'] === $userId,
                'paid_by_name'     => (string) $row['paid_by_name'],
                'paid_to_name'     => (string) $row['paid_to_name'],
                'settlement_date'  => (string) $row['settlement_date'],
                'date_formatted'   => date('M j, Y', strtotime((string) $row['settlement_date']) ?: 0),
                'status'           => (string) $row['status'],
                'amount_cents'     => $cents,
                'amount_formatted' => Money::format($cents, $currency),
            ];
        }

        return $rows;
    }
}
