<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Helpers\Money;
use App\Models\Group;
use App\Models\GroupDeposit;
use App\Models\GroupMember;
use App\Models\IndividualExpense;
use App\Models\Settlement;
use DateTimeImmutable;
use PDO;

/**
 * Computes real-time global and per-group financial dashboards strictly from
 * active database records in groups where the current user is an active member.
 *
 * All monetary arithmetic uses integer cents via Money::fromDecimalString().
 */
final class DashboardService
{
    private ?PDO $pdo;
    private Group $groups;
    private GroupService $groupService;
    private FinancialPeriodService $periods;

    public function __construct(
        ?PDO $pdo = null,
        ?Group $groups = null,
        ?GroupService $groupService = null,
        ?FinancialPeriodService $periods = null
    ) {
        $this->pdo = $pdo;
        $this->groups = $groups ?? new Group($pdo);
        $members = new GroupMember($pdo);
        $this->groupService = $groupService ?? new GroupService($this->groups, $members);
        $this->periods = $periods ?? new FinancialPeriodService(null, $this->groups, $this->groupService, null, null, null, null, null, $pdo);
    }

    private function db(): PDO
    {
        return $this->pdo ??= Database::connection();
    }

    /**
     * Build the full global dashboard analytics payload for $userId.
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
                    'total_groups'                  => 0,
                    'total_paid_cents'              => 0,
                    'total_paid_formatted'          => Money::format(0, $primaryCurrency),
                    'you_owe_cents'                 => 0,
                    'you_owe_formatted'             => Money::format(0, $primaryCurrency),
                    'owed_to_you_cents'             => 0,
                    'owed_to_you_formatted'         => Money::format(0, $primaryCurrency),
                    'my_individual_cents'           => 0,
                    'my_individual_formatted'       => Money::format(0, $primaryCurrency),
                    'currency_code'                 => $primaryCurrency,
                ],
                'balances'                   => [],
                'monthly_chart'              => array_values($monthlySeries),
                'group_chart'                => [],
                'recent_expenses'            => [],
                'recent_settlements'         => [],
                'recent_individual_expenses' => [],
            ];
        }

        $groupMeta = [];
        foreach ($activeGroups as $g) {
            $gid = (int) $g['id'];
            $groupMeta[$gid] = [
                'group_id'           => $gid,
                'group_name'         => (string) $g['name'],
                'currency_code'      => (string) $g['currency_code'],
                'group_type'         => (string) ($g['group_type'] ?? 'one_time'),
                'status'             => (string) ($g['status'] ?? 'active'),
                'total_spent_cents'  => 0,
                'user_share_cents'   => 0,
                'user_paid_cents'    => 0,
                'deposits_cents'     => 0,
                'pool_balance_cents' => 0,
            ];
        }

        $activeMembersByGroup = $this->fetchActiveMembersByGroup($groupIds);
        $memberNames = $this->fetchMemberNames($groupIds);

        // 0. Process active deposits into group pool balances
        $totalPaidCents = 0;
        $poolNetByGroup = [];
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

        // 1. Process active expenses in user's active groups
        $expensePayers = [];
        $poolExpenseIds = [];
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

        // 2. Process splits for active expenses
        $pairwiseByGroup = [];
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

        // 3. Process confirmed settlements
        foreach ($this->fetchConfirmedGroupSettlements($groupIds) as $settlement) {
            $gid = (int) $settlement['group_id'];
            $paidBy = (int) $settlement['paid_by'];
            $paidTo = (int) $settlement['paid_to'];
            $cents = Money::fromDecimalString((string) $settlement['amount']);

            $pairwiseByGroup[$gid][$paidBy][$paidTo] =
                ($pairwiseByGroup[$gid][$paidBy][$paidTo] ?? 0) - $cents;
        }

        // 4. Collapse pairwise balances per group matching BalanceService rules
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

        // 5. User's active individual charges/fines across groups
        $myIndividualCents = 0;
        $recentIndividual = [];
        foreach ($this->fetchUserIndividualExpenses($groupIds, $userId) as $ie) {
            $cents = Money::fromDecimalString((string) $ie['amount']);
            $myIndividualCents += $cents;
            if (count($recentIndividual) < 5) {
                $recentIndividual[] = [
                    'id'               => (int) $ie['id'],
                    'group_id'         => (int) $ie['group_id'],
                    'group_name'       => (string) $ie['group_name'],
                    'expense_type'     => (string) $ie['expense_type'],
                    'description'      => (string) $ie['description'],
                    'expense_date'     => (string) $ie['expense_date'],
                    'amount_cents'     => $cents,
                    'amount_formatted' => Money::format($cents, (string) $ie['currency_code']),
                ];
            }
        }

        // 6. Group-wise spending chart (sorted highest spending first)
        $groupChart = array_values($groupMeta);
        usort($groupChart, static fn (array $a, array $b): int => $b['total_spent_cents'] <=> $a['total_spent_cents']);
        foreach ($groupChart as &$gc) {
            $gc['total_spent_decimal'] = Money::toDecimal($gc['total_spent_cents']);
            $gc['user_share_decimal'] = Money::toDecimal($gc['user_share_cents']);
            $gc['total_spent_formatted'] = Money::format($gc['total_spent_cents'], $gc['currency_code']);
        }
        unset($gc);

        // 7. Format monthly chart decimals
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
                'my_individual_cents'     => $myIndividualCents,
                'my_individual_formatted' => Money::format($myIndividualCents, $primaryCurrency),
                'currency_code'           => $primaryCurrency,
            ],
            'balances'                   => $balanceItems,
            'monthly_chart'              => $monthlyChart,
            'group_chart'                => $groupChart,
            'recent_expenses'            => $this->fetchRecentExpenses($groupIds, $userId, 5),
            'recent_settlements'         => $this->fetchRecentSettlements($groupIds, $userId, 5),
            'recent_individual_expenses' => $recentIndividual,
        ];
    }

    /**
     * Detailed Group Financial Dashboard (§6) strictly scoped by group membership and optional period.
     *
     * Privacy rule:
     *  - Deposit history and group expenses are transparent to all active group members.
     *  - Individual charges/fines are itemized to admins for management, and to regular members
     *    only for their own user_id (hidden for other members).
     *
     * @return array<string, mixed>
     */
    public function groupDashboard(int $groupId, int $userId, ?int $periodId = null): array
    {
        $details = $this->groupService->details($groupId, $userId);
        $group = $details['group'];
        $currency = (string) ($group['currency_code'] ?? 'USD');
        $isAdmin = $details['membership']['role'] === GroupMember::ROLE_ADMIN;

        $depositModel = new GroupDeposit($this->db());
        $indModel = new IndividualExpense($this->db());

        $deposits = $depositModel->listForGroup($groupId, 200, false, $periodId);
        $memberDepositTotals = $depositModel->memberTotalsForGroup($groupId, $periodId);

        $expenses = $this->fetchGroupExpenseRows($groupId, $periodId);
        $individualTotalsByUser = $indModel->memberTotalsForGroup($groupId, $periodId);
        $visibleIndividualRows = $indModel->listForGroup(
            $groupId,
            $isAdmin ? null : $userId,
            $periodId,
            false,
            50
        );

        $totalDepositCents = array_sum($memberDepositTotals);
        $totalPoolExpenseCents = 0;
        $totalGroupExpenseCents = 0;
        $categoryTotalsCents = [];

        foreach ($expenses as $exp) {
            $amt = Money::fromDecimalString((string) $exp['amount']);
            $totalGroupExpenseCents += $amt;
            if ($exp['paid_by'] === null) {
                $totalPoolExpenseCents += $amt;
            }
            $cat = (string) ($exp['category'] ?? 'other');
            $categoryTotalsCents[$cat] = ($categoryTotalsCents[$cat] ?? 0) + $amt;
        }
        arsort($categoryTotalsCents);

        $totalIndividualExpenseCents = array_sum($individualTotalsByUser);
        $currentGroupBalanceCents = $totalDepositCents - $totalGroupExpenseCents;
        $availablePoolBalanceCents = $totalDepositCents - $totalPoolExpenseCents;

        // Build member-wise summary combining deposits, deposit history, and visible individual charges
        $depositsByMember = [];
        foreach ($deposits as $dep) {
            $dep['amount_cents'] = Money::fromDecimalString((string) $dep['amount']);
            $depositsByMember[(int) $dep['user_id']][] = $dep;
        }

        $memberSummary = [];
        foreach ($details['members'] as $m) {
            $uid = (int) $m['user_id'];
            $mDepositCents = $memberDepositTotals[$uid] ?? 0;
            $canViewMemberInd = $isAdmin || $uid === $userId;
            $mIndCents = $canViewMemberInd ? ($individualTotalsByUser[$uid] ?? 0) : null;
            $mDeposits = $depositsByMember[$uid] ?? [];

            $memberSummary[] = [
                'user_id'                    => $uid,
                'full_name'                  => (string) $m['full_name'],
                'role'                       => (string) $m['role'],
                'effective_from'             => (string) ($m['effective_from'] ?? ''),
                'total_deposit_cents'        => $mDepositCents,
                'total_deposit_formatted'    => Money::format($mDepositCents, $currency),
                'deposit_count'              => count($mDeposits),
                'deposit_history'            => $mDeposits,
                'individual_charges_cents'   => $mIndCents,
                'individual_charges_formatted' => $mIndCents !== null ? Money::format($mIndCents, $currency) : null,
            ];
        }

        $recentDeposits = array_slice($deposits, 0, 10);
        foreach ($recentDeposits as &$rd) {
            $rd['amount_cents'] = Money::fromDecimalString((string) $rd['amount']);
            $rd['amount_formatted'] = Money::format($rd['amount_cents'], $currency);
        }
        unset($rd);

        $recentExpenses = array_slice($expenses, 0, 10);
        foreach ($recentExpenses as &$re) {
            $re['amount_cents'] = Money::fromDecimalString((string) $re['amount']);
            $re['amount_formatted'] = Money::format($re['amount_cents'], $currency);
        }
        unset($re);

        $categoryChart = [];
        foreach ($categoryTotalsCents as $cat => $cents) {
            $categoryChart[] = [
                'category'         => $cat,
                'label'            => ucfirst($cat),
                'amount_cents'     => $cents,
                'amount_decimal'   => Money::toDecimal($cents),
                'amount_formatted' => Money::format($cents, $currency),
            ];
        }

        return [
            'group'         => $group,
            'is_admin'      => $isAdmin,
            'period_id'     => $periodId,
            'stats'         => [
                'total_deposit_cents'                => $totalDepositCents,
                'total_deposit_formatted'            => Money::format($totalDepositCents, $currency),
                'total_group_expense_cents'          => $totalGroupExpenseCents,
                'total_group_expense_formatted'      => Money::format($totalGroupExpenseCents, $currency),
                'total_pool_expense_cents'           => $totalPoolExpenseCents,
                'total_pool_expense_formatted'       => Money::format($totalPoolExpenseCents, $currency),
                'total_individual_expense_cents'     => $isAdmin ? $totalIndividualExpenseCents : ($individualTotalsByUser[$userId] ?? 0),
                'total_individual_expense_formatted' => Money::format($isAdmin ? $totalIndividualExpenseCents : ($individualTotalsByUser[$userId] ?? 0), $currency),
                'all_individual_expense_cents'       => $totalIndividualExpenseCents,
                'current_group_balance_cents'        => $currentGroupBalanceCents,
                'current_group_balance_formatted'    => Money::format($currentGroupBalanceCents, $currency),
                'available_pool_balance_cents'       => $availablePoolBalanceCents,
                'available_pool_balance_formatted'   => Money::format($availablePoolBalanceCents, $currency),
                'total_members'                      => count($details['members']),
                'currency_code'                      => $currency,
            ],
            'member_summary'             => $memberSummary,
            'recent_deposits'            => $recentDeposits,
            'recent_expenses'            => $recentExpenses,
            'recent_individual_expenses' => $visibleIndividualRows,
            'monthly_summary'            => $this->periods->listSummariesForGroup($groupId, $userId),
            'category_chart'             => $categoryChart,
        ];
    }

    // ------------------------------------------------------------------
    // Efficient prepared SQL queries (active records only)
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
             WHERE group_id IN ({$placeholders}) AND status = 'active'"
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
             WHERE group_id IN ({$placeholders}) AND status = 'active'"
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
             WHERE e.group_id IN ({$placeholders}) AND e.status = 'active'"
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
    private function fetchUserIndividualExpenses(array $groupIds, int $userId): array
    {
        $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
        $params = array_merge([$userId], $groupIds);
        $stmt = $this->db()->prepare(
            "SELECT ie.id, ie.group_id, ie.expense_type, ie.description, ie.amount, ie.expense_date,
                    g.name AS group_name, g.currency_code
             FROM individual_expenses ie
             INNER JOIN `groups` g ON g.id = ie.group_id
             WHERE ie.user_id = ?
               AND ie.status = 'active'
               AND ie.group_id IN ({$placeholders})
             ORDER BY ie.expense_date DESC, ie.id DESC"
        );
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    private function fetchGroupExpenseRows(int $groupId, ?int $periodId = null): array
    {
        $sql = "SELECT e.id, e.paid_by, e.financial_period_id, e.category, e.description, e.amount, e.expense_date,
                       COALESCE(payer.full_name, 'Group Balance') AS paid_by_name,
                       fp.period_key, fp.label AS period_label
                FROM expenses e
                LEFT JOIN users payer ON payer.id = e.paid_by
                LEFT JOIN financial_periods fp ON fp.id = e.financial_period_id
                WHERE e.group_id = :group_id AND e.status = 'active'";
        $params = ['group_id' => $groupId];

        if ($periodId !== null) {
            $sql .= ' AND e.financial_period_id = :period_id';
            $params['period_id'] = $periodId;
        }

        $sql .= ' ORDER BY e.expense_date DESC, e.id DESC';
        $stmt = $this->db()->prepare($sql);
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
            "SELECT e.id, e.group_id, e.paid_by, e.category, e.description, e.amount, e.expense_date,
                    g.name AS group_name, g.currency_code,
                    COALESCE(payer.full_name, 'Group Balance') AS paid_by_name,
                    my_split.amount AS my_share_amount
             FROM expenses e
             INNER JOIN `groups` g ON g.id = e.group_id
             LEFT JOIN users payer ON payer.id = e.paid_by
             LEFT JOIN expense_splits my_split
                    ON my_split.expense_id = e.id AND my_split.user_id = ?
             WHERE e.group_id IN ({$placeholders}) AND e.status = 'active'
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
                'category'             => (string) ($row['category'] ?? 'other'),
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
