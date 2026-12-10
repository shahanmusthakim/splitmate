<?php

use App\Core\Url;
use App\Helpers\Html;
use App\Helpers\Money;

/** @var array<string, mixed> $group */
/** @var array<int, array<string, mixed>> $members */
/** @var bool $isAdmin */
/** @var int $currentUserId */
/** @var array<string, mixed> $expensesData */
/** @var array{q?: string, paid_by?: int|string|null, category?: string, period_id?: string, date_from?: string, date_to?: string} $filters */
/** @var int|null $selectedPeriodId */
/** @var array<int, string> $categories */
/** @var array<int, string> $individualTypes */
/** @var array<string, mixed> $balancesSummary */
/** @var array<int, array<string, mixed>> $groupSettlements */
/** @var array{items: array<int, array<string, mixed>>, summary: array<string, int>} $depositsData */
/** @var array<string, mixed> $groupDashboard */
/** @var array{items: array<int, array<string, mixed>>, total_cents: int, my_total_cents: int, member_totals_cents: array<int, int>} $individualData */
/** @var array<int, array<string, mixed>> $auditLogs */
/** @var array<int, array<string, mixed>> $periodSummaries */
/** @var array<int, array<string, mixed>> $membershipHistory */
/** @var string $settlementToken */
/** @var array<string, string> $errors */
/** @var array<string, string> $old */
$groupId = (int) $group['id'];
$groupUrl = '/groups/' . $groupId;
$memberCount = count($members);
$currency = (string) ($group['currency_code'] ?? 'USD');
$isGroupClosed = ($group['status'] ?? 'active') === 'closed';
$isMonthlyGroup = ($group['group_type'] ?? 'one_time') === 'monthly';
$periodSummaries = $periodSummaries ?? [];
$membershipHistory = $membershipHistory ?? [];
$selectedPeriodId = $selectedPeriodId ?? null;
$categories = $categories ?? ['food', 'electricity', 'gas', 'internet', 'rent', 'transportation', 'maintenance', 'supplies', 'other'];
$individualTypes = $individualTypes ?? ['fine', 'penalty', 'extra_bill', 'custom'];
$groupDashboard = $groupDashboard ?? [];
$dashStats = $groupDashboard['stats'] ?? [];
$memberSummary = $groupDashboard['member_summary'] ?? [];
$categoryChart = $groupDashboard['category_chart'] ?? [];
$individualData = $individualData ?? ['items' => [], 'total_cents' => 0, 'my_total_cents' => 0, 'member_totals_cents' => []];
$individualItems = $individualData['items'] ?? [];
$auditLogs = $auditLogs ?? [];
$expenseItems = $expensesData['items'] ?? [];
$totalExpenses = (int) ($expensesData['total'] ?? 0);
$totalCents = (int) ($expensesData['total_cents'] ?? 0);
$currentPage = (int) ($expensesData['page'] ?? 1);
$totalPages = (int) ($expensesData['total_pages'] ?? 1);
$hasFilters = ($filters['q'] ?? '') !== ''
    || !empty($filters['paid_by'])
    || ($filters['category'] ?? '') !== ''
    || ($filters['date_from'] ?? '') !== ''
    || ($filters['date_to'] ?? '') !== '';
$userOwes = $balancesSummary['user_owes'] ?? [];
$pairwiseDebts = $balancesSummary['pairwise_debts'] ?? [];
$activeMemberMap = [];
foreach ($members as $m) {
    $activeMemberMap[(int) $m['user_id']] = true;
}
$adminPairwiseDebts = array_values(array_filter(
    $pairwiseDebts,
    static fn (array $d): bool => isset($activeMemberMap[(int) $d['from_user_id']], $activeMemberMap[(int) $d['to_user_id']])
));
$memberBalances = $balancesSummary['members'] ?? [];
$myNetCents = (int) ($balancesSummary['current_user_net_cents'] ?? 0);
$poolSummary = $depositsData['summary'] ?? ['total_deposits_cents' => 0, 'total_pool_expenses_cents' => 0, 'available_cents' => 0];
$poolBalanceCents = (int) ($poolSummary['available_cents'] ?? 0);
$totalDepositsCents = (int) ($poolSummary['total_deposits_cents'] ?? 0);
$totalPoolExpensesCents = (int) ($poolSummary['total_pool_expenses_cents'] ?? 0);
$depositItems = $depositsData['items'] ?? [];

$isIndividualOld = isset($old['expense_type']);
$isDepositOld = isset($old['deposit_date']) && !$isIndividualOld;
$paymentMethods = ['Cash', 'Bank Transfer', 'Mobile Wallet / bKash', 'Card', 'Check', 'Other'];

$pageUrl = static function (int $targetPage) use ($groupUrl, $filters, $selectedPeriodId): string {
    $params = array_filter([
        'q'         => $filters['q'] ?? '',
        'paid_by'   => $filters['paid_by'] ?? '',
        'category'  => $filters['category'] ?? '',
        'period_id' => $selectedPeriodId,
        'date_from' => $filters['date_from'] ?? '',
        'date_to'   => $filters['date_to'] ?? '',
        'page'      => $targetPage > 1 ? $targetPage : null,
    ], static fn (mixed $v): bool => $v !== null && $v !== '');

    $query = $params !== [] ? '?' . http_build_query($params) : '';
    return Url::to($groupUrl) . $query;
};

$badge = static function (string $role): string {
    return $role === 'admin'
        ? '<span class="rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700">Admin</span>'
        : '<span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">Member</span>';
};
$typeBadge = static function (string $type): string {
    return match ($type) {
        'fine' => '<span class="rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-medium text-rose-700">Fine</span>',
        'penalty' => '<span class="rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-800">Penalty</span>',
        'extra_bill' => '<span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-medium text-indigo-700">Extra bill</span>',
        default => '<span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700">Custom charge</span>',
    };
};
$typeLabel = static function (string $type): string {
    return match ($type) {
        'fine' => 'Fine',
        'penalty' => 'Penalty',
        'extra_bill' => 'Extra bill',
        default => 'Custom charge',
    };
};
$smallButton = 'inline-flex h-8 items-center rounded-lg px-2.5 text-xs font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500';
?>
<section class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8 space-y-6">
    <nav aria-label="Breadcrumb" class="text-sm text-slate-500">
        <a href="<?= Html::e(Url::to('/groups')) ?>" class="hover:text-slate-700 hover:underline">Groups</a>
        <span aria-hidden="true">/</span>
        <span class="text-slate-700"><?= Html::e($group['name']) ?></span>
    </nav>

    <!-- Header -->
    <div class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0 space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900 break-words"><?= Html::e($group['name']) ?></h1>
                    <?= $badge($isAdmin ? 'admin' : 'member') ?>
                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">
                        <?= $isMonthlyGroup ? 'Monthly Group' : 'One-Time Group' ?>
                    </span>
                    <?php if ($isGroupClosed): ?>
                        <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800">Closed (Read-only)</span>
                    <?php endif; ?>
                </div>
                <?php if (!empty($group['description'])): ?>
                    <p class="text-sm text-slate-600 break-words"><?= Html::e($group['description']) ?></p>
                <?php endif; ?>
                <p class="text-xs text-slate-500">
                    <span data-member-count><?= $memberCount ?></span> <span data-member-label><?= $memberCount === 1 ? 'member' : 'members' ?></span>
                    &middot; <?= Html::e($group['currency_code']) ?>
                    &middot; Started <?= Html::e((string) ($group['start_date'] ?? Html::date($group['created_at']))) ?>
                    <?php if (!empty($group['end_date'])): ?>
                        &middot; End date <?= Html::e((string) $group['end_date']) ?>
                    <?php endif; ?>
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                <?php if ($isAdmin && !$isGroupClosed && $adminPairwiseDebts !== []): ?>
                    <button type="button"
                            data-open-settle
                            class="inline-flex h-10 items-center rounded-lg border border-indigo-200 bg-indigo-50 px-4 text-sm font-medium text-indigo-700 hover:bg-indigo-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                        Settle up
                    </button>
                <?php endif; ?>
                <?php if ($isAdmin && !$isGroupClosed): ?>
                    <a href="<?= Html::e(Url::to($groupUrl . '/expenses/create')) ?>"
                       class="inline-flex h-10 items-center rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                        + Add expense
                    </a>
                <?php endif; ?>
                <a href="<?= Html::e(Url::to($groupUrl . '/export')) ?>"
                   class="inline-flex h-10 items-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                    Export CSV
                </a>
                <?php if ($isAdmin): ?>
                    <a href="<?= Html::e(Url::to($groupUrl . '/edit')) ?>"
                       class="inline-flex h-10 items-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-700 hover:bg-slate-50">
                        Edit group
                    </a>
                <?php endif; ?>
                <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/leave')) ?>"
                      data-confirm="Leave this group? You will lose access to it. Your past expenses and settlements stay in the group history.">
                    <?= Html::csrfField() ?>
                    <button type="submit"
                            class="inline-flex h-10 items-center rounded-lg border border-rose-200 bg-white px-4 text-sm font-medium text-rose-700 hover:bg-rose-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500">
                        Leave group
                    </button>
                </form>
            </div>
        </div>
    </div>

    <?php if ($isGroupClosed): ?>
        <div class="flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-900 sm:flex-row sm:items-center sm:justify-between">
            <p>
                <strong>This group is closed.</strong> Financial records and membership are read-only.
                <?= $isAdmin ? 'Reopen the group if additional changes are needed.' : '' ?>
            </p>
            <?php if ($isAdmin): ?>
                <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/reopen')) ?>" class="shrink-0">
                    <?= Html::csrfField() ?>
                    <button type="submit"
                            class="inline-flex h-9 items-center rounded-lg bg-emerald-600 px-3.5 text-xs font-medium text-white hover:bg-emerald-700">
                        Reopen group
                    </button>
                </form>
            <?php endif; ?>
        </div>
    <?php elseif (!$isAdmin): ?>
        <div class="rounded-xl border border-slate-200 bg-slate-50 px-5 py-3 text-xs text-slate-600">
            <strong class="font-semibold text-slate-800">Member Read-Only Access:</strong>
            You can view shared group deposits, balance, expense history, monthly reports, and your own individual charges. Only group admins can add, edit, or reverse financial records.
        </div>
    <?php endif; ?>

    <!-- Group Financial Dashboard (§6) -->
    <?php
    $statTotalDep = (int) ($dashStats['total_deposit_cents'] ?? $totalDepositsCents);
    $statTotalExp = (int) ($dashStats['total_group_expense_cents'] ?? 0);
    $statPoolExp = (int) ($dashStats['total_pool_expense_cents'] ?? $totalPoolExpensesCents);
    $statTotalInd = (int) ($dashStats['total_individual_expense_cents'] ?? ($isAdmin ? ($individualData['total_cents'] ?? 0) : ($individualData['my_total_cents'] ?? 0)));
    $statGroupBal = (int) ($dashStats['current_group_balance_cents'] ?? ($statTotalDep - $statTotalExp));
    $statTotalMem = (int) ($dashStats['total_members'] ?? $memberCount);
    ?>
    <section class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-5" aria-labelledby="group-dash-heading">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 id="group-dash-heading" class="text-lg font-semibold text-slate-900">Group Financial Dashboard</h2>
                <p class="text-xs text-slate-500">
                    Real-time deposits, group expenses, shared balance, and individual charges.
                    <?= $selectedPeriodId !== null ? 'Filtered to selected financial period.' : '' ?>
                </p>
            </div>
            <?php if ($periodSummaries !== []): ?>
                <form method="GET" action="<?= Html::e(Url::to($groupUrl)) ?>" class="flex items-center gap-2">
                    <label for="dashboard_period_id" class="text-xs font-medium text-slate-600">Period:</label>
                    <select id="dashboard_period_id" name="period_id" onchange="this.form.submit()"
                            class="h-9 rounded-lg border border-slate-300 bg-white px-2.5 text-xs text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">All periods</option>
                        <?php foreach ($periodSummaries as $p): ?>
                            <?php $pid = (int) $p['id']; ?>
                            <option value="<?= $pid ?>" <?= $selectedPeriodId === $pid ? 'selected' : '' ?>>
                                <?= Html::e((string) $p['label']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($selectedPeriodId !== null): ?>
                        <a href="<?= Html::e(Url::to($groupUrl)) ?>" class="text-xs font-medium text-indigo-600 hover:underline">Reset</a>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </div>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-4 space-y-1">
                <p class="text-[11px] font-medium uppercase tracking-wide text-slate-500">Total Deposit</p>
                <p class="text-xl font-semibold tabular-nums text-emerald-700">
                    <?= Html::e(Money::format($statTotalDep, $currency)) ?>
                </p>
                <p class="text-[11px] text-slate-500">Valid member deposits</p>
            </div>

            <div class="rounded-lg border border-slate-200 bg-slate-50 p-4 space-y-1">
                <p class="text-[11px] font-medium uppercase tracking-wide text-slate-500">Total Group Expense</p>
                <p class="text-xl font-semibold tabular-nums text-slate-900">
                    <?= Html::e(Money::format($statTotalExp, $currency)) ?>
                </p>
                <p class="text-[11px] text-slate-500">Pool paid: <?= Html::e(Money::format($statPoolExp, $currency)) ?></p>
            </div>

            <div class="rounded-lg border border-slate-200 bg-slate-50 p-4 space-y-1">
                <p class="text-[11px] font-medium uppercase tracking-wide text-slate-500">
                    <?= $isAdmin ? 'Individual Expenses' : 'Your Fines / Bills' ?>
                </p>
                <p class="text-xl font-semibold tabular-nums text-rose-700">
                    <?= Html::e(Money::format($statTotalInd, $currency)) ?>
                </p>
                <p class="text-[11px] text-slate-500"><?= $isAdmin ? 'Separate from group balance' : 'Personal extra charges' ?></p>
            </div>

            <div class="rounded-lg border border-slate-200 border-l-4 border-l-emerald-600 bg-white p-4 space-y-1">
                <p class="text-[11px] font-medium uppercase tracking-wide text-slate-500">Current Group Balance</p>
                <p class="text-xl font-semibold tabular-nums <?= $statGroupBal >= 0 ? 'text-emerald-700' : 'text-rose-700' ?>">
                    <?= Html::e(Money::format($statGroupBal, $currency)) ?>
                </p>
                <p class="text-[11px] text-slate-500">Deposits &minus; Group Expenses</p>
            </div>

            <div class="rounded-lg border border-slate-200 bg-slate-50 p-4 space-y-1 col-span-2 sm:col-span-1">
                <p class="text-[11px] font-medium uppercase tracking-wide text-slate-500">Total Members</p>
                <p class="text-xl font-semibold tabular-nums text-slate-900"><?= $statTotalMem ?></p>
                <p class="text-[11px] text-slate-500">Active participants</p>
            </div>
        </div>

        <?php if ($categoryChart !== []): ?>
            <div class="border-t border-slate-100 pt-4 space-y-2.5">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Spending by Category</p>
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    <?php $maxCat = max(1, (int) $categoryChart[0]['amount_cents']); ?>
                    <?php foreach ($categoryChart as $catRow): ?>
                        <?php $pct = min(100, (int) round(((int) $catRow['amount_cents'] / $maxCat) * 100)); ?>
                        <div class="rounded-lg border border-slate-100 bg-slate-50/70 px-3 py-2 space-y-1">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-medium text-slate-700"><?= Html::e((string) $catRow['label']) ?></span>
                                <span class="font-semibold tabular-nums text-slate-900"><?= Html::e((string) $catRow['amount_formatted']) ?></span>
                            </div>
                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-200">
                                <div class="h-full rounded-full bg-indigo-500" style="width: <?= $pct ?>%"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($memberSummary !== []): ?>
            <div class="border-t border-slate-100 pt-4 space-y-3">
                <h3 class="text-sm font-semibold text-slate-900">Member-wise Deposit &amp; Charge Summary</h3>
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-slate-200 text-[11px] font-medium uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="py-2 pr-4">Member</th>
                                <th class="py-2 pr-4">Joined / Effective</th>
                                <th class="py-2 pr-4 text-right">Total Deposited</th>
                                <th class="py-2 pr-4 text-right">Individual Charges</th>
                                <th class="py-2 text-right">Deposit History</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($memberSummary as $ms): ?>
                                <?php
                                $msUid = (int) $ms['user_id'];
                                $msHistory = $ms['deposit_history'] ?? [];
                                ?>
                                <tr>
                                    <td class="py-2.5 pr-4 font-medium text-slate-900">
                                        <?= Html::e((string) $ms['full_name']) ?>
                                        <?= $msUid === $currentUserId ? '<span class="text-slate-400 font-normal">(you)</span>' : '' ?>
                                    </td>
                                    <td class="py-2.5 pr-4 tabular-nums text-slate-500">
                                        <?= Html::e((string) ($ms['effective_from'] ?: 'Start')) ?>
                                    </td>
                                    <td class="py-2.5 pr-4 text-right font-semibold tabular-nums text-emerald-700">
                                        <?= Html::e((string) $ms['total_deposit_formatted']) ?>
                                    </td>
                                    <td class="py-2.5 pr-4 text-right font-medium tabular-nums <?= $ms['individual_charges_cents'] !== null ? 'text-rose-700' : 'text-slate-400' ?>">
                                        <?= $ms['individual_charges_formatted'] !== null ? Html::e((string) $ms['individual_charges_formatted']) : 'Private' ?>
                                    </td>
                                    <td class="py-2.5 text-right">
                                        <?php if ($msHistory === []): ?>
                                            <span class="text-slate-400">None</span>
                                        <?php else: ?>
                                            <details class="inline-block text-left">
                                                <summary class="cursor-pointer font-medium text-indigo-600 hover:underline">
                                                    <?= count($msHistory) ?> <?= count($msHistory) === 1 ? 'deposit' : 'deposits' ?>
                                                </summary>
                                                <ul class="mt-1.5 space-y-1 rounded-lg border border-slate-200 bg-white p-2 text-[11px] shadow-sm min-w-[220px]">
                                                    <?php foreach ($msHistory as $dh): ?>
                                                        <li class="flex items-center justify-between gap-2">
                                                            <span class="text-slate-600">
                                                                <?= Html::e((string) $dh['deposit_date']) ?>
                                                                <?= !empty($dh['payment_method']) ? ' (' . Html::e((string) $dh['payment_method']) . ')' : '' ?>
                                                            </span>
                                                            <span class="font-semibold tabular-nums text-emerald-700">
                                                                +<?= Html::e(Money::format((int) $dh['amount_cents'], $currency)) ?>
                                                            </span>
                                                        </li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            </details>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Member Cards -->
                <div class="space-y-2 md:hidden">
                    <?php foreach ($memberSummary as $ms): ?>
                        <?php $msUid = (int) $ms['user_id']; ?>
                        <div class="rounded-lg border border-slate-200 p-3 text-xs space-y-1">
                            <div class="flex items-center justify-between">
                                <span class="font-semibold text-slate-900">
                                    <?= Html::e((string) $ms['full_name']) ?><?= $msUid === $currentUserId ? ' (you)' : '' ?>
                                </span>
                                <span class="tabular-nums text-slate-500">From <?= Html::e((string) ($ms['effective_from'] ?: 'Start')) ?></span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-slate-500">Deposited (<?= (int) $ms['deposit_count'] ?>)</span>
                                <span class="font-semibold tabular-nums text-emerald-700"><?= Html::e((string) $ms['total_deposit_formatted']) ?></span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-slate-500">Individual charges</span>
                                <span class="font-medium tabular-nums <?= $ms['individual_charges_cents'] !== null ? 'text-rose-700' : 'text-slate-400' ?>">
                                    <?= $ms['individual_charges_formatted'] !== null ? Html::e((string) $ms['individual_charges_formatted']) : 'Private' ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </section>

    <!-- Financial Periods & Monthly Reports -->
    <section class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-4" aria-labelledby="periods-heading">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 id="periods-heading" class="text-lg font-semibold text-slate-900">
                    <?= $isMonthlyGroup ? 'Monthly Financial Cycles & Reports' : 'Financial Periods & Reports' ?>
                </h2>
                <p class="text-xs text-slate-500">Monthly totals, member participation windows, and published statements.</p>
            </div>

            <?php if ($isAdmin && !$isGroupClosed): ?>
                <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/periods')) ?>" class="flex items-center gap-2">
                    <?= Html::csrfField() ?>
                    <label for="new_period_key" class="sr-only">New period month (YYYY-MM)</label>
                    <input type="month" id="new_period_key" name="period_key" required
                           value="<?= Html::e((string) ($old['period_key'] ?? date('Y-m'))) ?>"
                           class="h-9 rounded-lg border border-slate-300 px-2.5 text-xs text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <button type="submit"
                            class="inline-flex h-9 items-center rounded-lg border border-slate-300 bg-white px-3 text-xs font-medium text-slate-700 hover:bg-slate-50">
                        + Open cycle
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($periodSummaries === []): ?>
            <p class="text-xs text-slate-500 py-3">No financial periods created yet.</p>
        <?php else: ?>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <?php foreach ($periodSummaries as $p): ?>
                    <?php
                    $pid = (int) $p['id'];
                    $pClosed = ($p['status'] ?? 'open') === 'closed';
                    $pPublished = !empty($p['published_at']);
                    $pNet = (int) ($p['net_balance_cents'] ?? 0);
                    ?>
                    <div class="rounded-lg border border-slate-200 p-4 space-y-2.5">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="text-sm font-semibold text-slate-900"><?= Html::e((string) $p['label']) ?></p>
                                <p class="text-[11px] text-slate-400"><?= Html::e((string) $p['start_date']) ?> &ndash; <?= Html::e((string) $p['end_date']) ?></p>
                            </div>
                            <div class="flex flex-wrap justify-end gap-1">
                                <span class="rounded-full px-2 py-0.5 text-[10px] font-medium <?= $pClosed ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-700' ?>">
                                    <?= $pClosed ? 'Closed' : 'Open' ?>
                                </span>
                                <?php if ($pPublished): ?>
                                    <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-medium text-indigo-700">Published</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <dl class="grid grid-cols-2 gap-2 text-xs pt-1">
                            <div>
                                <dt class="text-slate-500">Deposits</dt>
                                <dd class="font-semibold tabular-nums text-emerald-700"><?= Html::e(Money::format((int) $p['total_deposits_cents'], $currency)) ?></dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">Expenses</dt>
                                <dd class="font-semibold tabular-nums text-slate-900"><?= Html::e(Money::format((int) $p['total_group_expenses_cents'], $currency)) ?></dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">Individual</dt>
                                <dd class="font-semibold tabular-nums text-rose-700"><?= Html::e(Money::format((int) $p['total_individual_expenses_cents'], $currency)) ?></dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">Net Balance</dt>
                                <dd class="font-semibold tabular-nums <?= $pNet >= 0 ? 'text-emerald-700' : 'text-rose-700' ?>"><?= Html::e(Money::format($pNet, $currency)) ?></dd>
                            </div>
                        </dl>

                        <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-100">
                            <a href="<?= Html::e(Url::to($groupUrl . '/periods/' . $pid)) ?>"
                               class="text-xs font-medium text-indigo-600 hover:underline">
                                View report &rarr;
                            </a>
                            <?php if ($isAdmin): ?>
                                <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/periods/' . $pid . '/publish')) ?>">
                                    <?= Html::csrfField() ?>
                                    <button type="submit" class="text-xs font-medium text-slate-600 hover:text-indigo-700">
                                        <?= $pPublished ? 'Republish' : 'Publish' ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <div class="grid gap-6 lg:grid-cols-3">
        <!-- Left column: Group Fund / Deposits, Expenses & Settlements -->
        <div class="lg:col-span-2 space-y-6">

        <!-- Shared Group Balance & Member Deposits -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-5" aria-labelledby="group-fund-heading">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 id="group-fund-heading" class="text-lg font-semibold text-slate-900">Group Balance &amp; Deposits</h2>
                    <p class="text-xs text-slate-500">Shared pool funded by member deposits. Expenses default to paying from here.</p>
                </div>
                <div class="text-left sm:text-right">
                    <p class="text-xs uppercase tracking-wide text-slate-500">Available Group Balance</p>
                    <p class="text-xl font-semibold tabular-nums <?= $poolBalanceCents > 0 ? 'text-emerald-700' : 'text-slate-900' ?>">
                        <?= Html::e(Money::format($poolBalanceCents, $currency)) ?>
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs">
                <div>
                    <p class="text-slate-500">Total deposited</p>
                    <p class="mt-0.5 font-semibold tabular-nums text-slate-900"><?= Html::e(Money::format($totalDepositsCents, $currency)) ?></p>
                </div>
                <div>
                    <p class="text-slate-500">Paid from pool</p>
                    <p class="mt-0.5 font-semibold tabular-nums text-slate-900"><?= Html::e(Money::format($totalPoolExpensesCents, $currency)) ?></p>
                </div>
                <div>
                    <p class="text-slate-500">Remaining fund</p>
                    <p class="mt-0.5 font-semibold tabular-nums text-emerald-700"><?= Html::e(Money::format($poolBalanceCents, $currency)) ?></p>
                </div>
            </div>

            <?php if ($isAdmin && !$isGroupClosed): ?>
                <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/deposits')) ?>" class="space-y-3 rounded-lg border border-slate-200 p-4">
                    <?= Html::csrfField() ?>
                    <h3 class="text-sm font-semibold text-slate-900">Record member deposit (Admin only)</h3>
                    <div class="grid gap-3 sm:grid-cols-12">
                        <div class="sm:col-span-4">
                            <label for="deposit_user_id" class="block text-xs font-medium text-slate-700">Member <span class="text-rose-600">*</span></label>
                            <select id="deposit_user_id" name="user_id" required
                                    class="mt-1 block h-9 w-full rounded-lg border bg-white px-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= ($isDepositOld && isset($errors['user_id'])) ? 'border-rose-500' : 'border-slate-300' ?>">
                                <?php foreach ($members as $member): ?>
                                    <?php $mid = (int) $member['user_id']; ?>
                                    <option value="<?= $mid ?>" <?= ((int) (($isDepositOld ? ($old['user_id'] ?? $currentUserId) : $currentUserId))) === $mid ? 'selected' : '' ?>>
                                        <?= Html::e($member['full_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($isDepositOld && isset($errors['user_id'])): ?>
                                <p class="mt-1 text-xs text-rose-700"><?= Html::e($errors['user_id']) ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="sm:col-span-3">
                            <label for="deposit_amount" class="block text-xs font-medium text-slate-700">Amount (<?= Html::e($currency) ?>) <span class="text-rose-600">*</span></label>
                            <input type="text" id="deposit_amount" name="amount" required inputmode="decimal" autocomplete="off" placeholder="0.00"
                                   value="<?= Html::e($isDepositOld ? (string) ($old['amount'] ?? '') : '') ?>"
                                   class="mt-1 block h-9 w-full rounded-lg border px-2.5 text-right text-sm tabular-nums text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= ($isDepositOld && isset($errors['amount'])) ? 'border-rose-500' : 'border-slate-300' ?>">
                            <?php if ($isDepositOld && isset($errors['amount'])): ?>
                                <p class="mt-1 text-xs text-rose-700"><?= Html::e($errors['amount']) ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="sm:col-span-3">
                            <label for="deposit_date" class="block text-xs font-medium text-slate-700">Date <span class="text-rose-600">*</span></label>
                            <input type="date" id="deposit_date" name="deposit_date" required
                                   value="<?= Html::e($isDepositOld ? (string) ($old['deposit_date'] ?? date('Y-m-d')) : date('Y-m-d')) ?>"
                                   class="mt-1 block h-9 w-full rounded-lg border px-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= ($isDepositOld && isset($errors['deposit_date'])) ? 'border-rose-500' : 'border-slate-300' ?>">
                            <?php if ($isDepositOld && isset($errors['deposit_date'])): ?>
                                <p class="mt-1 text-xs text-rose-700"><?= Html::e($errors['deposit_date']) ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="sm:col-span-2 flex items-end">
                            <button type="submit"
                                    class="inline-flex h-9 w-full items-center justify-center rounded-lg bg-indigo-600 px-3 text-xs font-medium text-white hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                                Add deposit
                            </button>
                        </div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-12">
                        <div class="sm:col-span-4">
                            <label for="deposit_payment_method" class="sr-only">Payment method</label>
                            <select id="deposit_payment_method" name="payment_method"
                                    class="block h-9 w-full rounded-lg border border-slate-300 bg-white px-2.5 text-xs text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                <option value="">Payment method (optional)</option>
                                <?php $oldMethod = $isDepositOld ? (string) ($old['payment_method'] ?? '') : ''; ?>
                                <?php foreach ($paymentMethods as $pm): ?>
                                    <option value="<?= Html::e($pm) ?>" <?= $oldMethod === $pm ? 'selected' : '' ?>>
                                        <?= Html::e($pm) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="sm:col-span-8">
                            <label for="deposit_note" class="sr-only">Note (optional)</label>
                            <input type="text" id="deposit_note" name="note" maxlength="255" placeholder="Optional reference or note (e.g. Monthly contribution)"
                                   value="<?= Html::e($isDepositOld ? (string) ($old['note'] ?? '') : '') ?>"
                                   class="block h-9 w-full rounded-lg border border-slate-300 px-3 text-xs text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        </div>
                    </div>
                </form>
            <?php elseif ($isAdmin): ?>
                <p class="text-xs text-amber-800">Reopen this closed group to record, edit, or reverse deposits.</p>
            <?php else: ?>
                <p class="text-xs text-slate-500">Only group admins can record, edit, or reverse member deposits.</p>
            <?php endif; ?>

            <?php if ($depositItems === []): ?>
                <p class="text-sm text-slate-500">No deposits recorded in this view yet.</p>
            <?php else: ?>
                <ul class="divide-y divide-slate-200">
                    <?php foreach ($depositItems as $dep): ?>
                        <?php $depId = (int) $dep['id']; ?>
                        <li class="py-3 space-y-2 text-sm">
                            <div class="flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <p class="font-medium text-slate-900 truncate">
                                            <?= Html::e($dep['member_name']) ?> deposited
                                        </p>
                                        <?php if (!empty($dep['payment_method'])): ?>
                                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600">
                                                <?= Html::e((string) $dep['payment_method']) ?>
                                            </span>
                                        <?php endif; ?>
                                        <?php if (!empty($dep['period_label'])): ?>
                                            <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-medium text-indigo-700">
                                                <?= Html::e((string) $dep['period_label']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="text-xs text-slate-500 truncate">
                                        <?= Html::e(Html::date((string) $dep['deposit_date'])) ?>
                                        <?php if (!empty($dep['note'])): ?>
                                            &middot; <?= Html::e((string) $dep['note']) ?>
                                        <?php endif; ?>
                                        <?php if (!empty($dep['created_by_name'])): ?>
                                            &middot; Recorded by <?= Html::e((string) $dep['created_by_name']) ?>
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <span class="shrink-0 font-semibold tabular-nums text-emerald-700">
                                    +<?= Html::e(Money::format((int) $dep['amount_cents'], $currency)) ?>
                                </span>
                            </div>

                            <?php if ($isAdmin && !$isGroupClosed): ?>
                                <div class="flex flex-wrap items-start gap-2">
                                    <details class="text-xs">
                                        <summary class="cursor-pointer inline-flex h-7 items-center rounded-md border border-slate-300 bg-white px-2.5 font-medium text-slate-700 hover:bg-slate-50">
                                            Edit
                                        </summary>
                                        <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/deposits/' . $depId)) ?>" class="mt-2 grid gap-2 rounded-lg border border-slate-200 bg-slate-50 p-3 sm:grid-cols-12">
                                            <?= Html::csrfField() ?>
                                            <div class="sm:col-span-4">
                                                <select name="user_id" required class="h-8 w-full rounded border border-slate-300 bg-white px-2 text-xs">
                                                    <?php foreach ($members as $member): ?>
                                                        <?php $mid = (int) $member['user_id']; ?>
                                                        <option value="<?= $mid ?>" <?= (int) $dep['user_id'] === $mid ? 'selected' : '' ?>>
                                                            <?= Html::e($member['full_name']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="sm:col-span-3">
                                                <input type="text" name="amount" required inputmode="decimal" value="<?= Html::e((string) $dep['amount']) ?>" class="h-8 w-full rounded border border-slate-300 px-2 text-right tabular-nums text-xs">
                                            </div>
                                            <div class="sm:col-span-3">
                                                <input type="date" name="deposit_date" required value="<?= Html::e((string) $dep['deposit_date']) ?>" class="h-8 w-full rounded border border-slate-300 px-2 text-xs">
                                            </div>
                                            <div class="sm:col-span-2">
                                                <button type="submit" class="h-8 w-full rounded bg-indigo-600 px-2 text-xs font-medium text-white hover:bg-indigo-700">Save</button>
                                            </div>
                                            <div class="sm:col-span-4">
                                                <select name="payment_method" class="h-8 w-full rounded border border-slate-300 bg-white px-2 text-xs">
                                                    <option value="">Method (optional)</option>
                                                    <?php foreach ($paymentMethods as $pm): ?>
                                                        <option value="<?= Html::e($pm) ?>" <?= ($dep['payment_method'] ?? '') === $pm ? 'selected' : '' ?>><?= Html::e($pm) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="sm:col-span-8">
                                                <input type="text" name="note" maxlength="255" placeholder="Note" value="<?= Html::e((string) ($dep['note'] ?? '')) ?>" class="h-8 w-full rounded border border-slate-300 px-2 text-xs">
                                            </div>
                                        </form>
                                    </details>

                                    <details class="text-xs">
                                        <summary class="cursor-pointer inline-flex h-7 items-center rounded-md border border-rose-200 bg-white px-2.5 font-medium text-rose-700 hover:bg-rose-50">
                                            Reverse
                                        </summary>
                                        <form method="POST"
                                              action="<?= Html::e(Url::to($groupUrl . '/deposits/' . $depId . '/reverse')) ?>"
                                              data-confirm="Reverse this deposit of <?= Html::e(Money::format((int) $dep['amount_cents'], $currency)) ?>? It remains in audit history."
                                              class="mt-2 flex flex-wrap items-center gap-2 rounded-lg border border-rose-200 bg-rose-50/70 p-2.5">
                                            <?= Html::csrfField() ?>
                                            <input type="text" name="reason" maxlength="255" placeholder="Optional reversal reason"
                                                   class="h-8 min-w-[180px] flex-1 rounded border border-slate-300 bg-white px-2.5 text-xs">
                                            <button type="submit" class="h-8 rounded bg-rose-600 px-3 text-xs font-medium text-white hover:bg-rose-700">
                                                Confirm Reverse
                                            </button>
                                        </form>
                                    </details>
                                </div>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <!-- Individual Expenses, Fines, Penalties & Extra Bills (§5) -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-5" aria-labelledby="individual-expenses-heading">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 id="individual-expenses-heading" class="text-lg font-semibold text-slate-900">
                        Individual Expenses, Fines &amp; Extra Bills
                    </h2>
                    <p class="text-xs text-slate-500">
                        Assigned to one member individually. Never split across members or deducted from Group Balance.
                    </p>
                </div>
                <div class="text-left sm:text-right">
                    <p class="text-xs uppercase tracking-wide text-slate-500">
                        <?= $isAdmin ? 'Total Individual Charges' : 'Your Individual Charges' ?>
                    </p>
                    <p class="text-xl font-semibold tabular-nums <?= ($isAdmin ? (int) ($individualData['total_cents'] ?? 0) : (int) ($individualData['my_total_cents'] ?? 0)) > 0 ? 'text-rose-700' : 'text-slate-900' ?>">
                        <?= Html::e(Money::format($isAdmin ? (int) ($individualData['total_cents'] ?? 0) : (int) ($individualData['my_total_cents'] ?? 0), $currency)) ?>
                    </p>
                </div>
            </div>

            <?php if ($isAdmin && !$isGroupClosed): ?>
                <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/individual-expenses')) ?>" class="space-y-3 rounded-lg border border-slate-200 p-4">
                    <?= Html::csrfField() ?>
                    <h3 class="text-sm font-semibold text-slate-900">Assign individual fine, penalty, or extra bill (Admin only)</h3>
                    <div class="grid gap-3 sm:grid-cols-12">
                        <div class="sm:col-span-4">
                            <label for="ind_user_id" class="block text-xs font-medium text-slate-700">Member <span class="text-rose-600">*</span></label>
                            <select id="ind_user_id" name="user_id" required
                                    class="mt-1 block h-9 w-full rounded-lg border bg-white px-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= ($isIndividualOld && isset($errors['user_id'])) ? 'border-rose-500' : 'border-slate-300' ?>">
                                <?php foreach ($members as $member): ?>
                                    <?php $mid = (int) $member['user_id']; ?>
                                    <option value="<?= $mid ?>" <?= ($isIndividualOld && (int) ($old['user_id'] ?? 0) === $mid) ? 'selected' : '' ?>>
                                        <?= Html::e($member['full_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($isIndividualOld && isset($errors['user_id'])): ?>
                                <p class="mt-1 text-xs text-rose-700"><?= Html::e($errors['user_id']) ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="sm:col-span-3">
                            <label for="ind_expense_type" class="block text-xs font-medium text-slate-700">Type <span class="text-rose-600">*</span></label>
                            <select id="ind_expense_type" name="expense_type" required
                                    class="mt-1 block h-9 w-full rounded-lg border border-slate-300 bg-white px-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                <?php $oldType = $isIndividualOld ? (string) ($old['expense_type'] ?? 'extra_bill') : 'extra_bill'; ?>
                                <?php foreach ($individualTypes as $it): ?>
                                    <option value="<?= Html::e($it) ?>" <?= $oldType === $it ? 'selected' : '' ?>>
                                        <?= Html::e($typeLabel($it)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="sm:col-span-2">
                            <label for="ind_amount" class="block text-xs font-medium text-slate-700">Amount <span class="text-rose-600">*</span></label>
                            <input type="text" id="ind_amount" name="amount" required inputmode="decimal" placeholder="0.00"
                                   value="<?= Html::e($isIndividualOld ? (string) ($old['amount'] ?? '') : '') ?>"
                                   class="mt-1 block h-9 w-full rounded-lg border px-2.5 text-right text-sm tabular-nums text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= ($isIndividualOld && isset($errors['amount'])) ? 'border-rose-500' : 'border-slate-300' ?>">
                            <?php if ($isIndividualOld && isset($errors['amount'])): ?>
                                <p class="mt-1 text-xs text-rose-700"><?= Html::e($errors['amount']) ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="sm:col-span-3">
                            <label for="ind_date" class="block text-xs font-medium text-slate-700">Date <span class="text-rose-600">*</span></label>
                            <input type="date" id="ind_date" name="expense_date" required
                                   value="<?= Html::e($isIndividualOld ? (string) ($old['expense_date'] ?? date('Y-m-d')) : date('Y-m-d')) ?>"
                                   class="mt-1 block h-9 w-full rounded-lg border px-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= ($isIndividualOld && isset($errors['expense_date'])) ? 'border-rose-500' : 'border-slate-300' ?>">
                            <?php if ($isIndividualOld && isset($errors['expense_date'])): ?>
                                <p class="mt-1 text-xs text-rose-700"><?= Html::e($errors['expense_date']) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="flex flex-col gap-2 sm:flex-row">
                        <div class="flex-1">
                            <label for="ind_description" class="sr-only">Description</label>
                            <input type="text" id="ind_description" name="description" required minlength="2" maxlength="255"
                                   placeholder="Reason (e.g. Late rent fine, extra AC room charge)"
                                   value="<?= Html::e($isIndividualOld ? (string) ($old['description'] ?? '') : '') ?>"
                                   class="block h-9 w-full rounded-lg border px-3 text-xs text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= ($isIndividualOld && isset($errors['description'])) ? 'border-rose-500' : 'border-slate-300' ?>">
                            <?php if ($isIndividualOld && isset($errors['description'])): ?>
                                <p class="mt-1 text-xs text-rose-700"><?= Html::e($errors['description']) ?></p>
                            <?php endif; ?>
                        </div>
                        <button type="submit"
                                class="inline-flex h-9 shrink-0 items-center justify-center rounded-lg bg-slate-900 px-4 text-xs font-medium text-white hover:bg-slate-800">
                            + Add individual charge
                        </button>
                    </div>
                </form>
            <?php endif; ?>

            <?php if ($individualItems === []): ?>
                <p class="text-sm text-slate-500">
                    <?= $isAdmin ? 'No individual fines or extra bills recorded yet.' : 'You have no individual fines or extra bills.' ?>
                </p>
            <?php else: ?>
                <ul class="divide-y divide-slate-200">
                    <?php foreach ($individualItems as $ie): ?>
                        <?php $ieId = (int) $ie['id']; ?>
                        <li class="py-3 space-y-2 text-sm">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0 space-y-0.5">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <?= $typeBadge((string) $ie['expense_type']) ?>
                                        <span class="font-medium text-slate-900"><?= Html::e((string) $ie['description']) ?></span>
                                        <?php if (!empty($ie['period_label'])): ?>
                                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600">
                                                <?= Html::e((string) $ie['period_label']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="text-xs text-slate-500">
                                        Member: <span class="font-medium text-slate-700"><?= (int) $ie['user_id'] === $currentUserId ? 'You' : Html::e((string) $ie['member_name']) ?></span>
                                        &middot; <?= Html::e(Html::date((string) $ie['expense_date'])) ?>
                                    </p>
                                </div>
                                <span class="shrink-0 font-semibold tabular-nums text-rose-700">
                                    <?= Html::e(Money::format((int) $ie['amount_cents'], $currency)) ?>
                                </span>
                            </div>

                            <?php if ($isAdmin && !$isGroupClosed): ?>
                                <div class="flex flex-wrap items-start gap-2">
                                    <details class="text-xs">
                                        <summary class="cursor-pointer inline-flex h-7 items-center rounded-md border border-slate-300 bg-white px-2.5 font-medium text-slate-700 hover:bg-slate-50">
                                            Edit
                                        </summary>
                                        <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/individual-expenses/' . $ieId)) ?>" class="mt-2 grid gap-2 rounded-lg border border-slate-200 bg-slate-50 p-3 sm:grid-cols-12">
                                            <?= Html::csrfField() ?>
                                            <div class="sm:col-span-4">
                                                <select name="user_id" required class="h-8 w-full rounded border border-slate-300 bg-white px-2 text-xs">
                                                    <?php foreach ($members as $member): ?>
                                                        <?php $mid = (int) $member['user_id']; ?>
                                                        <option value="<?= $mid ?>" <?= (int) $ie['user_id'] === $mid ? 'selected' : '' ?>>
                                                            <?= Html::e($member['full_name']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="sm:col-span-3">
                                                <select name="expense_type" required class="h-8 w-full rounded border border-slate-300 bg-white px-2 text-xs">
                                                    <?php foreach ($individualTypes as $it): ?>
                                                        <option value="<?= Html::e($it) ?>" <?= $ie['expense_type'] === $it ? 'selected' : '' ?>>
                                                            <?= Html::e($typeLabel($it)) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="sm:col-span-2">
                                                <input type="text" name="amount" required inputmode="decimal" value="<?= Html::e((string) $ie['amount']) ?>" class="h-8 w-full rounded border border-slate-300 px-2 text-right tabular-nums text-xs">
                                            </div>
                                            <div class="sm:col-span-3">
                                                <input type="date" name="expense_date" required value="<?= Html::e((string) $ie['expense_date']) ?>" class="h-8 w-full rounded border border-slate-300 px-2 text-xs">
                                            </div>
                                            <div class="sm:col-span-9">
                                                <input type="text" name="description" required maxlength="255" value="<?= Html::e((string) $ie['description']) ?>" class="h-8 w-full rounded border border-slate-300 px-2.5 text-xs">
                                            </div>
                                            <div class="sm:col-span-3">
                                                <button type="submit" class="h-8 w-full rounded bg-indigo-600 px-2 text-xs font-medium text-white hover:bg-indigo-700">Save</button>
                                            </div>
                                        </form>
                                    </details>

                                    <details class="text-xs">
                                        <summary class="cursor-pointer inline-flex h-7 items-center rounded-md border border-rose-200 bg-white px-2.5 font-medium text-rose-700 hover:bg-rose-50">
                                            Reverse
                                        </summary>
                                        <form method="POST"
                                              action="<?= Html::e(Url::to($groupUrl . '/individual-expenses/' . $ieId . '/reverse')) ?>"
                                              data-confirm="Reverse this individual charge of <?= Html::e(Money::format((int) $ie['amount_cents'], $currency)) ?>?"
                                              class="mt-2 flex flex-wrap items-center gap-2 rounded-lg border border-rose-200 bg-rose-50/70 p-2.5">
                                            <?= Html::csrfField() ?>
                                            <input type="text" name="reason" maxlength="255" placeholder="Optional reversal reason"
                                                   class="h-8 min-w-[180px] flex-1 rounded border border-slate-300 bg-white px-2.5 text-xs">
                                            <button type="submit" class="h-8 rounded bg-rose-600 px-3 text-xs font-medium text-white hover:bg-rose-700">
                                                Confirm Reverse
                                            </button>
                                        </form>
                                    </details>
                                </div>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <div class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-5">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-lg font-semibold text-slate-900">Expenses</h2>
                    <p class="text-xs text-slate-500">
                        <span data-expense-count><?= $totalExpenses ?></span>
                        <?= $totalExpenses === 1 ? 'expense' : 'expenses' ?>
                        &middot; Total <span class="font-medium text-slate-700 tabular-nums"><?= Html::e(Money::format($totalCents, $currency)) ?></span>
                    </p>
                </div>
            </div>

            <!-- Search & Filters -->
            <form method="GET" action="<?= Html::e(Url::to($groupUrl)) ?>" class="grid gap-2.5 sm:grid-cols-12">
                <?php if ($selectedPeriodId !== null): ?>
                    <input type="hidden" name="period_id" value="<?= $selectedPeriodId ?>">
                <?php endif; ?>
                <div class="sm:col-span-4">
                    <label for="filter_q" class="sr-only">Search description</label>
                    <input type="search" id="filter_q" name="q"
                           value="<?= Html::e($filters['q'] ?? '') ?>"
                           placeholder="Search expenses..."
                           class="block h-9 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <div class="sm:col-span-2">
                    <label for="filter_category" class="sr-only">Category</label>
                    <select id="filter_category" name="category"
                            class="block h-9 w-full rounded-lg border border-slate-300 bg-white px-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">All categories</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= Html::e($cat) ?>" <?= ($filters['category'] ?? '') === $cat ? 'selected' : '' ?>>
                                <?= Html::e(ucfirst($cat)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label for="filter_paid_by" class="sr-only">Paid from / by</label>
                    <select id="filter_paid_by" name="paid_by"
                            class="block h-9 w-full rounded-lg border border-slate-300 bg-white px-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">All sources</option>
                        <option value="group" <?= ($filters['paid_by'] ?? null) === 'group' ? 'selected' : '' ?>>
                            Group Balance
                        </option>
                        <?php foreach ($members as $member): ?>
                            <?php $mid = (int) $member['user_id']; ?>
                            <option value="<?= $mid ?>" <?= ($filters['paid_by'] ?? null) === $mid ? 'selected' : '' ?>>
                                Paid by <?= Html::e($member['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label for="filter_date_from" class="sr-only">From date</label>
                    <input type="date" id="filter_date_from" name="date_from"
                           value="<?= Html::e($filters['date_from'] ?? '') ?>"
                           title="From date"
                           class="block h-9 w-full rounded-lg border border-slate-300 px-2.5 text-xs text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <div class="sm:col-span-2 flex gap-1.5">
                    <button type="submit"
                            class="inline-flex h-9 flex-1 items-center justify-center rounded-lg bg-slate-900 px-3 text-xs font-medium text-white hover:bg-slate-800">
                        Filter
                    </button>
                    <?php if ($hasFilters): ?>
                        <a href="<?= Html::e(Url::to($groupUrl . ($selectedPeriodId !== null ? '?period_id=' . $selectedPeriodId : ''))) ?>"
                           class="inline-flex h-9 items-center justify-center rounded-lg border border-slate-300 px-2.5 text-xs font-medium text-slate-600 hover:bg-slate-50">
                            Clear
                        </a>
                    <?php endif; ?>
                </div>
            </form>

            <div data-expense-status role="status" class="hidden rounded-lg border px-4 py-2.5 text-sm font-medium"></div>

            <?php if ($expenseItems === []): ?>
                <div class="rounded-lg border border-dashed border-slate-300 px-6 py-10 text-center space-y-2">
                    <p class="text-sm font-medium text-slate-900">
                        <?= $hasFilters ? 'No matching expenses' : 'No expenses yet' ?>
                    </p>
                    <p class="text-sm text-slate-500">
                        <?= $hasFilters
                            ? 'Try adjusting your search term or filter criteria.'
                            : ($isAdmin && !$isGroupClosed ? 'Add the first shared expense to split it equally among eligible members.' : 'No shared expenses recorded in this group yet.') ?>
                    </p>
                    <?php if (!$hasFilters && $isAdmin && !$isGroupClosed): ?>
                        <div class="pt-2">
                            <a href="<?= Html::e(Url::to($groupUrl . '/expenses/create')) ?>"
                               class="inline-flex h-9 items-center rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700">
                                Add first expense
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <ul class="divide-y divide-slate-200" data-expense-list>
                    <?php foreach ($expenseItems as $expense): ?>
                        <?php
                        $expenseId = (int) $expense['id'];
                        $splitSummary = implode(', ', array_map(
                            static fn (array $s): string => $s['full_name'] . ' (' . Money::format(Money::fromDecimalString((string) $s['amount']), $currency) . ')',
                            $expense['splits']
                        ));
                        $expCat = (string) ($expense['category'] ?? 'other');
                        ?>
                        <li class="py-4 space-y-2" data-expense-row="<?= $expenseId ?>">
                            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                <div class="min-w-0 space-y-1">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <p class="text-sm font-semibold text-slate-900 break-words">
                                            <?= Html::e($expense['description']) ?>
                                        </p>
                                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600">
                                            <?= Html::e(ucfirst($expCat)) ?>
                                        </span>
                                        <?php if (!empty($expense['period_label'])): ?>
                                            <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-medium text-indigo-700">
                                                <?= Html::e((string) $expense['period_label']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="text-xs text-slate-500">
                                        <?= Html::e(Html::date((string) $expense['expense_date'])) ?>
                                        &middot;
                                        <?php if (!empty($expense['is_pool_expense'])): ?>
                                            Paid from <span class="font-medium text-emerald-700">Group Balance</span>
                                        <?php else: ?>
                                            Paid by <span class="font-medium text-slate-700"><?= Html::e($expense['paid_by_name']) ?></span>
                                        <?php endif; ?>
                                        &middot; Split <?= (int) $expense['participant_count'] ?> ways
                                    </p>
                                    <p class="text-xs text-slate-500 break-words" title="<?= Html::e($splitSummary) ?>">
                                        Shares: <?= Html::e($splitSummary) ?>
                                    </p>
                                </div>

                                <div class="flex sm:flex-col items-baseline sm:items-end justify-between gap-1 shrink-0">
                                    <span class="text-base font-semibold tabular-nums text-slate-900">
                                        <?= Html::e(Money::format((int) $expense['amount_cents'], $currency)) ?>
                                    </span>
                                    <?php if ($expense['user_share_cents'] !== null): ?>
                                        <span class="text-xs font-medium tabular-nums text-indigo-700">
                                            Your share: <?= Html::e(Money::format((int) $expense['user_share_cents'], $currency)) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-xs text-slate-400">Not involved</span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <?php if (!empty($expense['can_manage']) && $isAdmin && !$isGroupClosed): ?>
                                <div class="flex flex-wrap gap-2 pt-1">
                                    <a href="<?= Html::e(Url::to($groupUrl . '/expenses/' . $expenseId . '/edit')) ?>"
                                       class="<?= $smallButton ?> border border-slate-300 bg-white text-slate-700 hover:bg-slate-50">
                                        Edit
                                    </a>
                                    <form method="POST"
                                          action="<?= Html::e(Url::to($groupUrl . '/expenses/' . $expenseId . '/reverse')) ?>"
                                          data-delete-expense="<?= $expenseId ?>"
                                          data-expense-title="<?= Html::e($expense['description']) ?>">
                                        <?= Html::csrfField() ?>
                                        <button type="submit"
                                                class="<?= $smallButton ?> text-rose-700 hover:bg-rose-50 disabled:opacity-50">
                                            Reverse
                                        </button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <?php if ($totalPages > 1): ?>
                    <nav aria-label="Expenses pagination" class="flex items-center justify-between border-t border-slate-200 pt-4 text-sm">
                        <span class="text-xs text-slate-500">
                            Page <?= $currentPage ?> of <?= $totalPages ?>
                        </span>
                        <div class="flex gap-2">
                            <?php if ($currentPage > 1): ?>
                                <a href="<?= Html::e($pageUrl($currentPage - 1)) ?>"
                                   class="inline-flex h-8 items-center rounded-lg border border-slate-300 px-3 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                    Previous
                                </a>
                            <?php endif; ?>
                            <?php if ($currentPage < $totalPages): ?>
                                <a href="<?= Html::e($pageUrl($currentPage + 1)) ?>"
                                   class="inline-flex h-8 items-center rounded-lg border border-slate-300 px-3 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                    Next
                                </a>
                            <?php endif; ?>
                        </div>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- Group Settlement History -->
        <div class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-semibold text-slate-900">Settlements</h2>
                <a href="<?= Html::e(Url::to('/settlements?group_id=' . $groupId)) ?>" class="text-xs font-medium text-indigo-600 hover:underline">
                    View all
                </a>
            </div>

            <?php if ($groupSettlements === []): ?>
                <p class="text-sm text-slate-500">No settlements recorded in this group yet.</p>
            <?php else: ?>
                <ul class="divide-y divide-slate-200">
                    <?php foreach ($groupSettlements as $s): ?>
                        <?php
                        $sCents = Money::fromDecimalString((string) $s['amount']);
                        $fromName = (int) $s['paid_by'] === $currentUserId ? 'You' : (string) $s['paid_by_name'];
                        $toName = (int) $s['paid_to'] === $currentUserId ? 'you' : (string) $s['paid_to_name'];
                        ?>
                        <li class="flex items-center justify-between gap-3 py-3 text-sm">
                            <div class="min-w-0">
                                <p class="font-medium text-slate-900">
                                    <?= Html::e($fromName) ?> paid <?= Html::e($toName) ?>
                                </p>
                                <p class="text-xs text-slate-500">
                                    <?= Html::e(Html::date((string) $s['settlement_date'])) ?>
                                    &middot;
                                    <span class="<?= $s['status'] === 'confirmed' ? 'text-emerald-700' : 'text-amber-700' ?>">
                                        <?= $s['status'] === 'confirmed' ? 'Confirmed' : 'Pending' ?>
                                    </span>
                                </p>
                            </div>
                            <span class="shrink-0 font-semibold tabular-nums text-slate-900">
                                <?= Html::e(Money::format($sCents, $currency)) ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <!-- Audit Log History -->
        <?php
        $visibleAuditLogs = array_values(array_filter(
            $auditLogs,
            static fn (array $log): bool => $isAdmin
                || ($log['entity_type'] ?? '') !== 'individual_expense'
                || (int) ($log['target_user_id'] ?? 0) === $currentUserId
        ));
        ?>
        <section class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6" aria-labelledby="audit-history-heading">
            <details>
                <summary id="audit-history-heading" class="flex cursor-pointer items-center justify-between text-sm font-semibold text-slate-900">
                    <span>Audit History (<?= count($visibleAuditLogs) ?> recent events)</span>
                    <span class="text-xs font-normal text-indigo-600">Show / Hide</span>
                </summary>
                <?php if ($visibleAuditLogs === []): ?>
                    <p class="mt-3 text-xs text-slate-500">No audit trail events recorded yet.</p>
                <?php else: ?>
                    <ul class="mt-4 divide-y divide-slate-100 text-xs">
                        <?php foreach ($visibleAuditLogs as $log): ?>
                            <li class="py-2.5 space-y-0.5">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="font-medium text-slate-900">
                                        <?= Html::e((string) $log['actor_name']) ?>
                                        <span class="font-normal text-slate-600"><?= Html::e((string) $log['action']) ?></span>
                                        <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium text-slate-700">
                                            <?= Html::e(str_replace('_', ' ', (string) $log['entity_type'])) ?>
                                        </span>
                                        <?php if (!empty($log['target_user_name'])): ?>
                                            <span class="text-slate-600">for <?= Html::e((string) $log['target_user_name']) ?></span>
                                        <?php endif; ?>
                                    </span>
                                    <span class="tabular-nums text-slate-400"><?= Html::e((string) $log['created_at']) ?></span>
                                </div>
                                <?php if (!empty($log['reason'])): ?>
                                    <p class="text-slate-500">Reason: <?= Html::e((string) $log['reason']) ?></p>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </details>
        </section>
        </div>

        <!-- Right Sidebar: Balances + Members -->
        <aside class="space-y-6">
        <section class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-4" aria-labelledby="balances-heading">
            <div class="flex items-center justify-between">
                <h2 id="balances-heading" class="text-lg font-semibold text-slate-900">Balances</h2>
                <?php if ($myNetCents > 0): ?>
                    <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 tabular-nums">
                        Owed <?= Html::e(Money::format($myNetCents, $currency)) ?>
                    </span>
                <?php elseif ($myNetCents < 0): ?>
                    <span class="rounded-full bg-rose-50 px-2.5 py-0.5 text-xs font-medium text-rose-700 tabular-nums">
                        You owe <?= Html::e(Money::format(abs($myNetCents), $currency)) ?>
                    </span>
                <?php else: ?>
                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600">
                        Settled up
                    </span>
                <?php endif; ?>
            </div>

            <div class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-xs">
                <span class="font-medium text-slate-600">Group Balance (Pool)</span>
                <span class="font-semibold tabular-nums text-emerald-700">
                    <?= Html::e(Money::format($poolBalanceCents, $currency)) ?>
                </span>
            </div>

            <?php if ($pairwiseDebts === []): ?>
                <p class="text-sm text-slate-500">No direct inter-member debts in this group.</p>
            <?php else: ?>
                <ul class="divide-y divide-slate-200">
                    <?php foreach ($pairwiseDebts as $debt): ?>
                        <?php
                        $iOwe = (int) $debt['from_user_id'] === $currentUserId;
                        $owedToMe = (int) $debt['to_user_id'] === $currentUserId;
                        $debtAmount = Money::format((int) $debt['amount_cents'], $currency);
                        $canSettle = $isAdmin && !$isGroupClosed && isset(
                            $activeMemberMap[(int) $debt['from_user_id']],
                            $activeMemberMap[(int) $debt['to_user_id']]
                        );
                        ?>
                        <li class="flex items-center justify-between gap-3 py-2.5 text-sm">
                            <div class="min-w-0">
                                <?php if ($iOwe): ?>
                                    <p class="text-slate-900">
                                        You owe <span class="font-medium"><?= Html::e($debt['to_name']) ?></span>
                                    </p>
                                    <p class="text-xs font-semibold tabular-nums text-rose-700"><?= Html::e($debtAmount) ?></p>
                                <?php elseif ($owedToMe): ?>
                                    <p class="text-slate-900">
                                        <span class="font-medium"><?= Html::e($debt['from_name']) ?></span> owes you
                                    </p>
                                    <p class="text-xs font-semibold tabular-nums text-emerald-700"><?= Html::e($debtAmount) ?></p>
                                <?php else: ?>
                                    <p class="text-slate-700">
                                        <?= Html::e($debt['from_name']) ?> owes <?= Html::e($debt['to_name']) ?>
                                    </p>
                                    <p class="text-xs font-medium tabular-nums text-slate-600"><?= Html::e($debtAmount) ?></p>
                                <?php endif; ?>
                            </div>
                            <?php if ($canSettle): ?>
                                <button type="button"
                                        data-open-settle
                                        data-settle-from="<?= (int) $debt['from_user_id'] ?>"
                                        data-settle-to="<?= (int) $debt['to_user_id'] ?>"
                                        class="inline-flex h-8 shrink-0 items-center rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 text-xs font-medium text-indigo-700 hover:bg-indigo-100">
                                    Settle
                                </button>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <details class="border-t border-slate-200 pt-3">
                <summary class="cursor-pointer text-xs font-medium text-slate-600 hover:text-slate-900">
                    Member net balances
                </summary>
                <ul class="mt-2.5 divide-y divide-slate-100 text-xs">
                    <?php foreach ($memberBalances as $mb): ?>
                        <?php $net = (int) $mb['net_cents']; ?>
                        <?php $deposited = (int) ($mb['deposits_cents'] ?? 0); ?>
                        <li class="flex items-center justify-between py-1.5">
                            <span class="truncate pr-2 text-slate-700">
                                <?= Html::e($mb['full_name']) ?><?= empty($mb['active']) ? ' (former)' : '' ?>
                                <?php if ($deposited > 0): ?>
                                    <span class="text-slate-400">(dep <?= Html::e(Money::format($deposited, $currency)) ?>)</span>
                                <?php endif; ?>
                            </span>
                            <span class="shrink-0 font-semibold tabular-nums <?= $net > 0 ? 'text-emerald-700' : ($net < 0 ? 'text-rose-700' : 'text-slate-500') ?>">
                                <?= $net > 0 ? '+' : '' ?><?= Html::e(Money::format($net, $currency)) ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </details>
        </section>

        <!-- Members -->
        <div class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-4" aria-labelledby="members-heading">
            <h2 id="members-heading" class="text-lg font-semibold text-slate-900">Members</h2>

            <?php if ($isAdmin && !$isGroupClosed): ?>
                <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/members')) ?>" data-add-member novalidate class="space-y-2.5">
                    <?= Html::csrfField() ?>
                    <label for="member_email" class="block text-sm font-medium text-slate-700">Add a registered user by email</label>
                    <div class="flex gap-2">
                        <input type="email" id="member_email" name="email" required maxlength="255" autocomplete="off"
                               value="<?= Html::e($old['email'] ?? '') ?>"
                               aria-invalid="<?= isset($errors['email']) ? 'true' : 'false' ?>"
                               aria-describedby="member_email_error"
                               placeholder="friend@example.com"
                               class="block h-10 w-full min-w-0 rounded-lg border px-3 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= isset($errors['email']) ? 'border-rose-500' : 'border-slate-300 focus:border-indigo-500' ?>">
                        <button type="submit"
                                class="inline-flex h-10 shrink-0 items-center rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:opacity-50">
                            Add
                        </button>
                    </div>
                    <div>
                        <label for="member_effective_from" class="block text-xs font-medium text-slate-600">
                            Join effective date <span class="font-normal text-slate-400">(for late-joiner expense eligibility)</span>
                        </label>
                        <input type="date" id="member_effective_from" name="effective_from"
                               min="<?= Html::e((string) ($group['start_date'] ?? '')) ?>"
                               value="<?= Html::e((string) ($old['effective_from'] ?? date('Y-m-d'))) ?>"
                               class="mt-1 block h-9 w-full rounded-lg border px-2.5 text-xs text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= isset($errors['effective_from']) ? 'border-rose-500' : 'border-slate-300' ?>">
                        <?php if (isset($errors['effective_from'])): ?>
                            <p class="mt-1 text-xs text-rose-700"><?= Html::e($errors['effective_from']) ?></p>
                        <?php endif; ?>
                    </div>
                    <p id="member_email_error" class="text-xs text-rose-700 <?= isset($errors['email']) ? '' : 'hidden' ?>">
                        <?= Html::e($errors['email'] ?? '') ?>
                    </p>
                    <p data-add-member-status role="status" class="hidden text-xs text-emerald-700"></p>
                </form>
            <?php endif; ?>

            <ul class="divide-y divide-slate-200" data-member-list>
                <?php foreach ($members as $member): ?>
                    <?php
                    $memberId = (int) $member['user_id'];
                    $isSelf = $memberId === $currentUserId;
                    $memberUrl = $groupUrl . '/members/' . $memberId;
                    ?>
                    <li class="py-3 space-y-2">
                        <div class="flex items-center gap-3">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-semibold text-slate-700" aria-hidden="true">
                                <?= Html::e(Html::initials((string) $member['full_name'])) ?>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-slate-900">
                                    <?= Html::e($member['full_name']) ?><?= $isSelf ? ' <span class="font-normal text-slate-500">(you)</span>' : '' ?>
                                </p>
                                <p class="truncate text-xs text-slate-500"><?= Html::e($member['email']) ?></p>
                                <p class="truncate text-[11px] text-slate-400">Effective from <?= Html::e((string) ($member['effective_from'] ?? '')) ?></p>
                            </div>
                            <?= $badge((string) $member['role']) ?>
                        </div>

                        <?php if ($isAdmin && !$isSelf && !$isGroupClosed): ?>
                            <div class="flex flex-wrap gap-2 pl-12">
                                <form method="POST" action="<?= Html::e(Url::to($memberUrl . '/role')) ?>">
                                    <?= Html::csrfField() ?>
                                    <?php if ($member['role'] === 'admin'): ?>
                                        <input type="hidden" name="role" value="member">
                                        <button type="submit" class="<?= $smallButton ?> border border-slate-300 bg-white text-slate-700 hover:bg-slate-50">Make member</button>
                                    <?php else: ?>
                                        <input type="hidden" name="role" value="admin">
                                        <button type="submit" class="<?= $smallButton ?> border border-slate-300 bg-white text-slate-700 hover:bg-slate-50">Make admin</button>
                                    <?php endif; ?>
                                </form>
                                <form method="POST" action="<?= Html::e(Url::to($memberUrl . '/remove')) ?>"
                                      data-confirm="Remove <?= Html::e($member['full_name']) ?> from this group? Their past expenses and settlements are kept.">
                                    <?= Html::csrfField() ?>
                                    <button type="submit" class="<?= $smallButton ?> text-rose-700 hover:bg-rose-50">Remove</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>

            <?php if ($membershipHistory !== []): ?>
                <details class="border-t border-slate-200 pt-3">
                    <summary class="cursor-pointer text-xs font-medium text-slate-600 hover:text-slate-900">
                        Membership history (<?= count($membershipHistory) ?> records)
                    </summary>
                    <ul class="mt-2.5 space-y-1.5 text-xs text-slate-600">
                        <?php foreach ($membershipHistory as $stint): ?>
                            <li class="flex items-center justify-between gap-2">
                                <span class="truncate font-medium text-slate-800"><?= Html::e((string) $stint['full_name']) ?></span>
                                <span class="shrink-0 tabular-nums text-slate-500">
                                    <?= Html::e((string) $stint['effective_from']) ?> &rarr; <?= !empty($stint['effective_to']) ? Html::e((string) $stint['effective_to']) : 'Present' ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </details>
            <?php endif; ?>

            <?php if ($isAdmin): ?>
                <!-- Row cloned by groups.js after a member is added via Fetch. __USER_ID__ is replaced in JS. -->
                <template id="member-row-template">
                    <li class="py-3 space-y-2">
                        <div class="flex items-center gap-3">
                            <span data-field="initials" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-semibold text-slate-700" aria-hidden="true"></span>
                            <div class="min-w-0 flex-1">
                                <p data-field="full_name" class="truncate text-sm font-medium text-slate-900"></p>
                                <p data-field="email" class="truncate text-xs text-slate-500"></p>
                                <p data-field="effective_from" class="truncate text-[11px] text-slate-400"></p>
                            </div>
                            <?= $badge('member') ?>
                        </div>
                        <div class="flex flex-wrap gap-2 pl-12">
                            <form method="POST" data-action-template="<?= Html::e(Url::to($groupUrl . '/members/__USER_ID__/role')) ?>">
                                <?= Html::csrfField() ?>
                                <input type="hidden" name="role" value="admin">
                                <button type="submit" class="<?= $smallButton ?> border border-slate-300 bg-white text-slate-700 hover:bg-slate-50">Make admin</button>
                            </form>
                            <form method="POST" data-action-template="<?= Html::e(Url::to($groupUrl . '/members/__USER_ID__/remove')) ?>"
                                  data-confirm="Remove this member from the group? Their past expenses and settlements are kept.">
                                <?= Html::csrfField() ?>
                                <button type="submit" class="<?= $smallButton ?> text-rose-700 hover:bg-rose-50">Remove</button>
                            </form>
                        </div>
                    </li>
                </template>
            <?php endif; ?>
        </div>
        </aside>
    </div>
</section>

<?php if ($isAdmin && !$isGroupClosed && $adminPairwiseDebts !== []): ?>
<!-- Record Settlement Modal (Admin only) -->
<div id="settle-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="settle-modal-title"
     class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center bg-slate-900/50 p-0 sm:p-4">
    <div class="w-full sm:max-w-md rounded-t-2xl sm:rounded-xl bg-white p-6 shadow-lg space-y-5">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <h2 id="settle-modal-title" class="text-lg font-semibold text-slate-900">Record settlement</h2>
            <button type="button" data-close-settle aria-label="Close modal"
                    class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-700">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <form method="POST"
              action="<?= Html::e(Url::to($groupUrl . '/settlements')) ?>"
              data-settlement-form
              data-currency="<?= Html::e($currency) ?>"
              novalidate
              class="space-y-4">
            <?= Html::csrfField() ?>
            <input type="hidden" name="submission_token" value="<?= Html::e($settlementToken) ?>">
            <input type="hidden" name="paid_by" value="<?= (int) $adminPairwiseDebts[0]['from_user_id'] ?>">

            <div data-settle-alert role="alert" class="hidden rounded-lg border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-700"></div>

            <div>
                <label for="settle_paid_to" class="block text-sm font-medium text-slate-700">
                    Outstanding balance to settle <span class="text-rose-600" aria-hidden="true">*</span>
                </label>
                <select id="settle_paid_to" name="paid_to" required
                        aria-describedby="settle_paid_to_error"
                        class="mt-1.5 block h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <?php foreach ($adminPairwiseDebts as $debt): ?>
                        <?php $cents = (int) $debt['amount_cents']; ?>
                        <option value="<?= (int) $debt['to_user_id'] ?>"
                                data-from-id="<?= (int) $debt['from_user_id'] ?>"
                                data-from-name="<?= Html::e($debt['from_name']) ?>"
                                data-max-cents="<?= $cents ?>"
                                data-name="<?= Html::e($debt['to_name']) ?>">
                            <?= Html::e($debt['from_name']) ?> pays <?= Html::e($debt['to_name']) ?> (<?= Html::e(Money::format($cents, $currency)) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <p id="settle_paid_to_error" class="mt-1 hidden text-xs text-rose-700"></p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="settle_amount" class="block text-sm font-medium text-slate-700">
                        Amount (<?= Html::e($currency) ?>) <span class="text-rose-600" aria-hidden="true">*</span>
                    </label>
                    <input type="text"
                           id="settle_amount"
                           name="amount"
                           required
                           inputmode="decimal"
                           autocomplete="off"
                           aria-describedby="settle_amount_help settle_amount_error"
                           class="mt-1.5 block h-10 w-full rounded-lg border border-slate-300 px-3 text-right text-sm font-medium tabular-nums text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <p id="settle_amount_help" class="mt-1 text-xs text-slate-500">Max --</p>
                    <p id="settle_amount_error" class="mt-1 hidden text-xs text-rose-700"></p>
                </div>

                <div>
                    <label for="settle_date" class="block text-sm font-medium text-slate-700">
                        Date <span class="text-rose-600" aria-hidden="true">*</span>
                    </label>
                    <input type="date"
                           id="settle_date"
                           name="settlement_date"
                           required
                           value="<?= Html::e(date('Y-m-d')) ?>"
                           aria-describedby="settle_date_error"
                           class="mt-1.5 block h-10 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <p id="settle_date_error" class="mt-1 hidden text-xs text-rose-700"></p>
                </div>
            </div>

            <p data-settle-preview class="rounded-lg bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600"></p>

            <div class="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
                <button type="button" data-close-settle
                        class="inline-flex h-10 items-center justify-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    Cancel
                </button>
                <button type="submit" data-settle-submit
                        class="inline-flex h-10 items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-60">
                    <span data-settle-spinner class="hidden h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent" aria-hidden="true"></span>
                    <span data-settle-label>Record settlement</span>
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
