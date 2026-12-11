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
/** @var array{items: array<int, array<string, mixed>>, summary: array<string, int>} $depositsData */
/** @var array<string, mixed> $groupDashboard */
/** @var array{items: array<int, array<string, mixed>>, total_cents: int, my_total_cents: int, member_totals_cents: array<int, int>} $individualData */
/** @var array<int, array<string, mixed>> $auditLogs */
/** @var array<int, array<string, mixed>> $periodSummaries */
/** @var array<int, array<string, mixed>> $membershipHistory */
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
$pairwiseDebts = $balancesSummary['pairwise_debts'] ?? [];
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
<section class="mx-auto max-w-6xl px-4 py-6 sm:py-8 sm:px-6 lg:px-8 space-y-6" data-group-tabs-root>
    <nav aria-label="Breadcrumb" class="flex items-center gap-1.5 text-xs font-medium text-slate-500">
        <a href="<?= Html::e(Url::to('/groups')) ?>" class="hover:text-slate-800 transition-colors">Groups</a>
        <span aria-hidden="true">/</span>
        <span class="text-slate-900 truncate"><?= Html::e($group['name']) ?></span>
    </nav>

    <!-- Compact Fintech Group Header -->
    <div class="sm-card p-5 sm:p-6 space-y-5">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="min-w-0 space-y-1.5">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-slate-900 break-words"><?= Html::e($group['name']) ?></h1>
                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                        <?= $isMonthlyGroup ? 'Monthly' : 'One-time' ?>
                    </span>
                    <?php if ($isGroupClosed): ?>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-800">
                            <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                            Closed
                        </span>
                    <?php else: ?>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                            Active
                        </span>
                    <?php endif; ?>
                    <?= $badge($isAdmin ? 'admin' : 'member') ?>
                </div>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
                    <span><span data-member-count class="font-medium text-slate-700"><?= $memberCount ?></span> <span data-member-label><?= $memberCount === 1 ? 'member' : 'members' ?></span></span>
                    <span>&middot;</span>
                    <span><?= Html::e($group['currency_code']) ?></span>
                    <span>&middot;</span>
                    <span>Started <?= Html::e((string) ($group['start_date'] ?? Html::date($group['created_at']))) ?></span>
                    <?php if (!empty($group['end_date'])): ?>
                        <span>&middot;</span>
                        <span>Ends <?= Html::e((string) $group['end_date']) ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <?php if ($isAdmin && !$isGroupClosed): ?>
                    <a href="<?= Html::e(Url::to($groupUrl . '/expenses/create')) ?>"
                       class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-indigo-600 px-3.5 text-sm font-medium text-white shadow-sm transition-colors hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg>
                        <span>+ Add expense</span>
                    </a>
                <?php endif; ?>
                <a href="<?= Html::e(Url::to($groupUrl . '/export')) ?>"
                   class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                    <svg class="h-4 w-4 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
                    <span>Export</span>
                </a>
                <?php if ($isAdmin): ?>
                    <a href="<?= Html::e(Url::to($groupUrl . '/edit')) ?>"
                       class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-50">
                        <svg class="h-4 w-4 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7M18.5 2.5a2.121 2.121 0 113 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                        <span>Edit</span>
                    </a>
                <?php endif; ?>
                <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/leave')) ?>"
                      data-confirm="Leave this group? You will lose access to it. Your past expenses and deposits stay in the group history.">
                    <?= Html::csrfField() ?>
                    <button type="submit"
                            class="inline-flex h-9 items-center rounded-lg border border-rose-200 bg-white px-3 text-sm font-medium text-rose-600 transition-colors hover:bg-rose-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500">
                        Leave
                    </button>
                </form>
            </div>
        </div>

        <!-- 4-Tab Navigation -->
        <div role="tablist" aria-label="Group sections" class="sm-tab-nav -mb-5 sm:-mb-6">
            <button type="button" role="tab" id="tab-btn-overview" aria-controls="tab-panel-overview" aria-selected="true" data-tab-target="overview" class="sm-tab-btn">
                Overview
            </button>
            <button type="button" role="tab" id="tab-btn-transactions" aria-controls="tab-panel-transactions" aria-selected="false" data-tab-target="transactions" class="sm-tab-btn">
                Transactions
                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600 tabular-nums"><?= $totalExpenses + count($depositItems) ?></span>
            </button>
            <button type="button" role="tab" id="tab-btn-members" aria-controls="tab-panel-members" aria-selected="false" data-tab-target="members" class="sm-tab-btn">
                Members
                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600 tabular-nums"><?= $memberCount ?></span>
            </button>
            <button type="button" role="tab" id="tab-btn-reports" aria-controls="tab-panel-reports" aria-selected="false" data-tab-target="reports" class="sm-tab-btn">
                Reports
            </button>
        </div>
    </div>

    <?php if ($isGroupClosed): ?>
        <div class="flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 px-5 py-3.5 text-sm text-amber-900 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-xs sm:text-sm"><strong>Closed group.</strong> Financial records and membership are read-only.</p>
            <?php if ($isAdmin): ?>
                <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/reopen')) ?>" class="shrink-0">
                    <?= Html::csrfField() ?>
                    <button type="submit"
                            class="inline-flex h-8 items-center rounded-lg bg-emerald-600 px-3 text-xs font-medium text-white hover:bg-emerald-700">
                        Reopen group
                    </button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- TAB 1: OVERVIEW -->
    <div id="tab-panel-overview" role="tabpanel" aria-labelledby="tab-btn-overview" data-tab-panel="overview" class="space-y-6">

    <!-- Financial Overview -->
    <?php
    $statTotalDep = (int) ($dashStats['total_deposit_cents'] ?? $totalDepositsCents);
    $statTotalExp = (int) ($dashStats['total_group_expense_cents'] ?? 0);
    $statGroupBal = (int) ($dashStats['current_group_balance_cents'] ?? ($statTotalDep - $statTotalExp));
    $statTotalMem = (int) ($dashStats['total_members'] ?? $memberCount);
    $netByUserId = [];
    foreach ($memberBalances as $mbRow) {
        $netByUserId[(int) $mbRow['user_id']] = (int) ($mbRow['net_cents'] ?? 0);
    }
    ?>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="group-dash-heading" class="text-base font-semibold text-slate-900">Financial Overview</h2>
        <?php if ($periodSummaries !== []): ?>
            <form method="GET" action="<?= Html::e(Url::to($groupUrl)) ?>" class="flex items-center gap-2">
                <label for="dashboard_period_id" class="text-xs font-medium text-slate-500">Period</label>
                <select id="dashboard_period_id" name="period_id" onchange="this.form.submit()"
                        class="h-9 rounded-lg border border-slate-200 bg-white px-3 text-xs font-medium text-slate-700 shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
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

    <!-- 4 Prominent KPI Cards -->
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="sm-card p-5 flex flex-col justify-between gap-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-medium text-slate-500">Total Deposits</span>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0l-5 5m5-5l5 5"/></svg>
                </span>
            </div>
            <p class="text-2xl font-semibold tracking-tight tabular-nums text-emerald-700">
                <?= Html::e(Money::format($statTotalDep, $currency)) ?>
            </p>
        </div>

        <div class="sm-card p-5 flex flex-col justify-between gap-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-medium text-slate-500">Total Expenses</span>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-rose-50 text-rose-600">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l5-5m-5 5l-5-5"/></svg>
                </span>
            </div>
            <p class="text-2xl font-semibold tracking-tight tabular-nums text-slate-900">
                <?= Html::e(Money::format($statTotalExp, $currency)) ?>
            </p>
        </div>

        <div class="sm-card p-5 flex flex-col justify-between gap-3 ring-1 ring-indigo-500/15">
            <div class="flex items-center justify-between">
                <span class="text-xs font-medium text-slate-500">Available Balance</span>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12V7H5a2 2 0 010-4h14v4M3 5v14a2 2 0 002 2h16v-5M18 12a2 2 0 100 4h4v-4h-4z"/></svg>
                </span>
            </div>
            <p class="text-2xl font-semibold tracking-tight tabular-nums <?= $statGroupBal >= 0 ? 'text-emerald-700' : 'text-rose-700' ?>">
                <?= Html::e(Money::format($statGroupBal, $currency)) ?>
            </p>
        </div>

        <div class="sm-card p-5 flex flex-col justify-between gap-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-medium text-slate-500">Total Members</span>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-slate-100 text-slate-600">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2M9 7a4 4 0 100 8 4 4 0 000-8zm14 14v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>
                </span>
            </div>
            <p class="text-2xl font-semibold tracking-tight tabular-nums text-slate-900">
                <?= $statTotalMem ?>
            </p>
        </div>
    </div>

    <?php if ($categoryChart !== []): ?>
        <section class="sm-card p-5 sm:p-6 space-y-4">
            <h3 class="text-sm font-semibold text-slate-900">Spending by Category</h3>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <?php $maxCat = max(1, (int) $categoryChart[0]['amount_cents']); ?>
                <?php foreach ($categoryChart as $catRow): ?>
                    <?php $pct = min(100, (int) round(((int) $catRow['amount_cents'] / $maxCat) * 100)); ?>
                    <div class="rounded-lg border border-slate-100 bg-slate-50/60 px-3.5 py-2.5 space-y-1.5">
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
        </section>
    <?php endif; ?>

    <!-- Member Financial Summary -->
    <?php if ($memberSummary !== []): ?>
        <section class="sm-card overflow-hidden">
            <div class="border-b border-slate-200 px-5 py-4 sm:px-6">
                <h3 class="text-sm font-semibold text-slate-900">Member Financial Summary</h3>
            </div>

            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50/70 text-xs font-medium uppercase tracking-wider text-slate-500">
                        <tr>
                            <th scope="col" class="py-3 px-6">Member</th>
                            <th scope="col" class="py-3 px-4 text-right">Total Deposited</th>
                            <th scope="col" class="py-3 px-4 text-right">Individual Charges</th>
                            <th scope="col" class="py-3 px-4 text-right">Balance / Status</th>
                            <th scope="col" class="py-3 px-6 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($memberSummary as $ms): ?>
                            <?php
                            $msUid = (int) $ms['user_id'];
                            $msName = (string) $ms['full_name'];
                            $msHistory = $ms['deposit_history'] ?? [];
                            $msNetCents = $netByUserId[$msUid] ?? 0;
                            $msParts = preg_split('/\s+/', trim($msName)) ?: ['U'];
                            $msInitials = '';
                            foreach (array_slice($msParts, 0, 2) as $part) {
                                $msInitials .= strtoupper(mb_substr($part, 0, 1, 'UTF-8'));
                            }
                            $historyPayload = array_map(static fn (array $dh): array => [
                                'date'   => (string) ($dh['deposit_date'] ?? ''),
                                'method' => (string) ($dh['payment_method'] ?? ''),
                                'note'   => (string) ($dh['note'] ?? ''),
                                'amount' => '+' . Money::format((int) ($dh['amount_cents'] ?? 0), $currency),
                            ], $msHistory);
                            ?>
                            <tr class="transition-colors hover:bg-slate-50/80">
                                <td class="py-3.5 px-6">
                                    <div class="flex items-center gap-3">
                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-xs font-semibold text-indigo-700">
                                            <?= Html::e($msInitials) ?>
                                        </span>
                                        <div class="min-w-0">
                                            <p class="font-medium text-slate-900 truncate">
                                                <?= Html::e($msName) ?>
                                                <?= $msUid === $currentUserId ? '<span class="ml-1 text-xs font-normal text-slate-400">(you)</span>' : '' ?>
                                            </p>
                                            <?php if (!empty($ms['effective_from'])): ?>
                                                <p class="text-xs text-slate-400">From <?= Html::e((string) $ms['effective_from']) ?></p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 text-right font-semibold tabular-nums text-emerald-700">
                                    <?= Html::e((string) $ms['total_deposit_formatted']) ?>
                                </td>
                                <td class="py-3.5 px-4 text-right font-medium tabular-nums <?= $ms['individual_charges_cents'] !== null ? 'text-rose-700' : 'text-slate-400' ?>">
                                    <?= $ms['individual_charges_formatted'] !== null ? Html::e((string) $ms['individual_charges_formatted']) : 'Private' ?>
                                </td>
                                <td class="py-3.5 px-4 text-right">
                                    <?php if ($msNetCents > 0): ?>
                                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium tabular-nums text-emerald-700">
                                            +<?= Html::e(Money::format($msNetCents, $currency)) ?>
                                        </span>
                                    <?php elseif ($msNetCents < 0): ?>
                                        <span class="inline-flex items-center rounded-full bg-rose-50 px-2.5 py-0.5 text-xs font-medium tabular-nums text-rose-700">
                                            &minus;<?= Html::e(Money::format(abs($msNetCents), $currency)) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600">
                                            Balanced
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3.5 px-6 text-right">
                                    <?php if ($msHistory === []): ?>
                                        <span class="text-xs text-slate-400">&mdash;</span>
                                    <?php else: ?>
                                        <button type="button"
                                                data-member-history-btn
                                                data-member-name="<?= Html::e($msName) ?>"
                                                data-member-history="<?= Html::e(json_encode($historyPayload, JSON_UNESCAPED_UNICODE) ?: '[]') ?>"
                                                class="inline-flex h-8 items-center rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-medium text-slate-700 transition-colors hover:bg-slate-50">
                                            History (<?= count($msHistory) ?>)
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Member Summary Cards -->
            <div class="divide-y divide-slate-100 md:hidden">
                <?php foreach ($memberSummary as $ms): ?>
                    <?php
                    $msUid = (int) $ms['user_id'];
                    $msName = (string) $ms['full_name'];
                    $msHistory = $ms['deposit_history'] ?? [];
                    $msNetCents = $netByUserId[$msUid] ?? 0;
                    $historyPayload = array_map(static fn (array $dh): array => [
                        'date'   => (string) ($dh['deposit_date'] ?? ''),
                        'method' => (string) ($dh['payment_method'] ?? ''),
                        'note'   => (string) ($dh['note'] ?? ''),
                        'amount' => '+' . Money::format((int) ($dh['amount_cents'] ?? 0), $currency),
                    ], $msHistory);
                    ?>
                    <div class="p-4 space-y-2.5 text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-medium text-slate-900">
                                <?= Html::e($msName) ?><?= $msUid === $currentUserId ? ' (you)' : '' ?>
                            </span>
                            <?php if ($msNetCents > 0): ?>
                                <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium tabular-nums text-emerald-700">+<?= Html::e(Money::format($msNetCents, $currency)) ?></span>
                            <?php elseif ($msNetCents < 0): ?>
                                <span class="rounded-full bg-rose-50 px-2 py-0.5 text-xs font-medium tabular-nums text-rose-700">&minus;<?= Html::e(Money::format(abs($msNetCents), $currency)) ?></span>
                            <?php else: ?>
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600">Balanced</span>
                            <?php endif; ?>
                        </div>
                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <div>
                                <span class="text-slate-400">Deposited</span>
                                <p class="font-semibold tabular-nums text-emerald-700"><?= Html::e((string) $ms['total_deposit_formatted']) ?></p>
                            </div>
                            <div class="text-right">
                                <span class="text-slate-400">Charges</span>
                                <p class="font-medium tabular-nums <?= $ms['individual_charges_cents'] !== null ? 'text-rose-700' : 'text-slate-400' ?>">
                                    <?= $ms['individual_charges_formatted'] !== null ? Html::e((string) $ms['individual_charges_formatted']) : 'Private' ?>
                                </p>
                            </div>
                        </div>
                        <?php if ($msHistory !== []): ?>
                            <button type="button"
                                    data-member-history-btn
                                    data-member-name="<?= Html::e($msName) ?>"
                                    data-member-history="<?= Html::e(json_encode($historyPayload, JSON_UNESCAPED_UNICODE) ?: '[]') ?>"
                                    class="inline-flex h-8 w-full items-center justify-center rounded-lg border border-slate-200 bg-white text-xs font-medium text-slate-700 hover:bg-slate-50">
                                View Deposit History (<?= count($msHistory) ?>)
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <!-- Member Deposit History Modal -->
    <div id="member-history-modal"
         hidden
         role="dialog"
         aria-modal="true"
         aria-labelledby="member-history-modal-title"
         class="hidden fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
        <div class="sm-card w-full max-w-md overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h3 id="member-history-modal-title" class="text-base font-semibold text-slate-900">Deposit History</h3>
                <button type="button" data-close-history-modal aria-label="Close"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                    &times;
                </button>
            </div>
            <ul id="member-history-modal-list" class="max-h-80 divide-y divide-slate-100 overflow-y-auto px-5 py-2 text-sm"></ul>
        </div>
    </div>
    </div><!-- /tab-panel-overview -->

    <!-- TAB 4: REPORTS -->
    <div id="tab-panel-reports" role="tabpanel" aria-labelledby="tab-btn-reports" data-tab-panel="reports" hidden class="hidden space-y-6">
    <!-- Financial Periods & Monthly Reports -->
    <section class="sm-card overflow-hidden" aria-labelledby="periods-heading">
        <div class="flex flex-col gap-3 border-b border-slate-200 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <h2 id="periods-heading" class="text-base font-semibold text-slate-900">
                <?= $isMonthlyGroup ? 'Monthly Financial Periods' : 'Financial Periods' ?>
            </h2>

            <?php if ($isAdmin && !$isGroupClosed): ?>
                <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/periods')) ?>" class="flex items-center gap-2">
                    <?= Html::csrfField() ?>
                    <label for="new_period_key" class="sr-only">New period month (YYYY-MM)</label>
                    <input type="month" id="new_period_key" name="period_key" required
                           value="<?= Html::e((string) ($old['period_key'] ?? date('Y-m'))) ?>"
                           class="h-9 rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <button type="submit"
                            class="inline-flex h-9 items-center rounded-lg border border-slate-200 bg-white px-3 text-xs font-medium text-slate-700 hover:bg-slate-50">
                        + Open cycle
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($periodSummaries === []): ?>
            <div class="px-6 py-10 text-center text-sm text-slate-500">No financial periods created yet.</div>
        <?php else: ?>
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50/70 text-xs font-medium uppercase tracking-wider text-slate-500">
                        <tr>
                            <th scope="col" class="py-3 px-6">Month</th>
                            <th scope="col" class="py-3 px-4 text-right">Deposits</th>
                            <th scope="col" class="py-3 px-4 text-right">Expenses</th>
                            <th scope="col" class="py-3 px-4 text-right">Closing Balance</th>
                            <th scope="col" class="py-3 px-4 text-center">Status</th>
                            <th scope="col" class="py-3 px-6 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($periodSummaries as $p): ?>
                            <?php
                            $pid = (int) $p['id'];
                            $pClosed = ($p['status'] ?? 'open') === 'closed';
                            $pPublished = !empty($p['published_at']);
                            $pNet = (int) ($p['net_balance_cents'] ?? 0);
                            ?>
                            <tr class="transition-colors hover:bg-slate-50/80">
                                <td class="py-3.5 px-6">
                                    <p class="font-medium text-slate-900"><?= Html::e((string) $p['label']) ?></p>
                                    <p class="text-xs tabular-nums text-slate-400"><?= Html::e((string) $p['start_date']) ?> &ndash; <?= Html::e((string) $p['end_date']) ?></p>
                                </td>
                                <td class="py-3.5 px-4 text-right font-semibold tabular-nums text-emerald-700">
                                    <?= Html::e(Money::format((int) $p['total_deposits_cents'], $currency)) ?>
                                </td>
                                <td class="py-3.5 px-4 text-right font-medium tabular-nums text-slate-900">
                                    <?= Html::e(Money::format((int) $p['total_group_expenses_cents'], $currency)) ?>
                                </td>
                                <td class="py-3.5 px-4 text-right font-semibold tabular-nums <?= $pNet >= 0 ? 'text-emerald-700' : 'text-rose-700' ?>">
                                    <?= Html::e(Money::format($pNet, $currency)) ?>
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <div class="inline-flex flex-wrap justify-center gap-1">
                                        <span class="rounded-full px-2.5 py-0.5 text-xs font-medium <?= $pClosed ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-700' ?>">
                                            <?= $pClosed ? 'Closed' : 'Open' ?>
                                        </span>
                                        <?php if ($pPublished): ?>
                                            <span class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-medium text-indigo-700">Published</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="py-3.5 px-6 text-right">
                                    <div class="inline-flex items-center gap-2">
                                        <a href="<?= Html::e(Url::to($groupUrl . '/periods/' . $pid)) ?>"
                                           class="inline-flex h-8 items-center rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                            Report
                                        </a>
                                        <?php if ($isAdmin): ?>
                                            <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/periods/' . $pid . '/publish')) ?>">
                                                <?= Html::csrfField() ?>
                                                <button type="submit" class="inline-flex h-8 items-center rounded-lg bg-indigo-50 px-2.5 text-xs font-medium text-indigo-700 hover:bg-indigo-100">
                                                    <?= $pPublished ? 'Republish' : 'Publish' ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Period Cards -->
            <div class="divide-y divide-slate-100 md:hidden">
                <?php foreach ($periodSummaries as $p): ?>
                    <?php
                    $pid = (int) $p['id'];
                    $pClosed = ($p['status'] ?? 'open') === 'closed';
                    $pPublished = !empty($p['published_at']);
                    $pNet = (int) ($p['net_balance_cents'] ?? 0);
                    ?>
                    <div class="p-4 space-y-2.5 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-semibold text-slate-900"><?= Html::e((string) $p['label']) ?></span>
                            <span class="rounded-full px-2 py-0.5 text-[11px] font-medium <?= $pClosed ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-700' ?>">
                                <?= $pClosed ? 'Closed' : 'Open' ?>
                            </span>
                        </div>
                        <div class="grid grid-cols-3 gap-2">
                            <div>
                                <span class="text-slate-400">Deposits</span>
                                <p class="font-semibold tabular-nums text-emerald-700"><?= Html::e(Money::format((int) $p['total_deposits_cents'], $currency)) ?></p>
                            </div>
                            <div>
                                <span class="text-slate-400">Expenses</span>
                                <p class="font-medium tabular-nums text-slate-900"><?= Html::e(Money::format((int) $p['total_group_expenses_cents'], $currency)) ?></p>
                            </div>
                            <div class="text-right">
                                <span class="text-slate-400">Closing</span>
                                <p class="font-semibold tabular-nums <?= $pNet >= 0 ? 'text-emerald-700' : 'text-rose-700' ?>"><?= Html::e(Money::format($pNet, $currency)) ?></p>
                            </div>
                        </div>
                        <div class="flex items-center justify-between pt-1">
                            <a href="<?= Html::e(Url::to($groupUrl . '/periods/' . $pid)) ?>" class="font-medium text-indigo-600 hover:underline">View report &rarr;</a>
                            <?php if ($isAdmin): ?>
                                <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/periods/' . $pid . '/publish')) ?>">
                                    <?= Html::csrfField() ?>
                                    <button type="submit" class="font-medium text-slate-600 hover:text-indigo-700"><?= $pPublished ? 'Republish' : 'Publish' ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Audit Log History -->
    <?php
    $visibleAuditLogs = array_values(array_filter(
        $auditLogs,
        static fn (array $log): bool => $isAdmin
            || ($log['entity_type'] ?? '') !== 'individual_expense'
            || (int) ($log['target_user_id'] ?? 0) === $currentUserId
    ));
    ?>
    <section class="sm-card p-5 sm:p-6 space-y-4" aria-labelledby="audit-history-heading">
        <div class="flex items-center justify-between">
            <h3 id="audit-history-heading" class="text-base font-semibold text-slate-900">Audit Trail</h3>
            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600 tabular-nums"><?= count($visibleAuditLogs) ?></span>
        </div>
        <?php if ($visibleAuditLogs === []): ?>
            <p class="text-sm text-slate-500">No audit events recorded yet.</p>
        <?php else: ?>
            <ul class="divide-y divide-slate-100 text-xs">
                <?php foreach ($visibleAuditLogs as $log): ?>
                    <li class="py-3 space-y-0.5">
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
    </section>
    </div><!-- /tab-panel-reports -->

    <!-- TAB 2: TRANSACTIONS -->
    <div id="tab-panel-transactions" role="tabpanel" aria-labelledby="tab-btn-transactions" data-tab-panel="transactions" hidden class="hidden space-y-6">
        <div class="space-y-6">

        <!-- Member Deposits & Group Balance -->
        <section class="sm-card p-5 sm:p-6 space-y-5" aria-labelledby="group-fund-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="group-fund-heading" class="text-base font-semibold text-slate-900">Member Deposits</h2>
                <div class="inline-flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-1.5 text-xs border border-slate-200">
                    <span class="text-slate-500">Available Balance</span>
                    <span class="font-semibold tabular-nums <?= $poolBalanceCents >= 0 ? 'text-emerald-700' : 'text-rose-700' ?>">
                        <?= Html::e(Money::format($poolBalanceCents, $currency)) ?>
                    </span>
                </div>
            </div>

            <?php if ($isAdmin && !$isGroupClosed): ?>
                <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/deposits')) ?>" class="space-y-3 rounded-lg border border-slate-200 bg-slate-50/60 p-4">
                    <?= Html::csrfField() ?>
                    <div class="grid gap-3 sm:grid-cols-12">
                        <div class="sm:col-span-4">
                            <label for="deposit_user_id" class="block text-xs font-medium text-slate-700">Member <span class="text-rose-600">*</span></label>
                            <select id="deposit_user_id" name="user_id" required
                                    class="mt-1 block h-9 w-full rounded-lg border bg-white px-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= ($isDepositOld && isset($errors['user_id'])) ? 'border-rose-500' : 'border-slate-200' ?>">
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
                                   class="mt-1 block h-9 w-full rounded-lg border bg-white px-2.5 text-right text-sm tabular-nums text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= ($isDepositOld && isset($errors['amount'])) ? 'border-rose-500' : 'border-slate-200' ?>">
                            <?php if ($isDepositOld && isset($errors['amount'])): ?>
                                <p class="mt-1 text-xs text-rose-700"><?= Html::e($errors['amount']) ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="sm:col-span-3">
                            <label for="deposit_date" class="block text-xs font-medium text-slate-700">Date <span class="text-rose-600">*</span></label>
                            <input type="date" id="deposit_date" name="deposit_date" required
                                   value="<?= Html::e($isDepositOld ? (string) ($old['deposit_date'] ?? date('Y-m-d')) : date('Y-m-d')) ?>"
                                   class="mt-1 block h-9 w-full rounded-lg border bg-white px-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= ($isDepositOld && isset($errors['deposit_date'])) ? 'border-rose-500' : 'border-slate-200' ?>">
                            <?php if ($isDepositOld && isset($errors['deposit_date'])): ?>
                                <p class="mt-1 text-xs text-rose-700"><?= Html::e($errors['deposit_date']) ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="sm:col-span-2 flex items-end">
                            <button type="submit"
                                    class="inline-flex h-9 w-full items-center justify-center rounded-lg bg-indigo-600 px-3 text-xs font-medium text-white shadow-sm transition-colors hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                                Add Deposit
                            </button>
                        </div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-12">
                        <div class="sm:col-span-4">
                            <label for="deposit_payment_method" class="sr-only">Payment method</label>
                            <select id="deposit_payment_method" name="payment_method"
                                    class="block h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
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
                            <label for="deposit_note" class="sr-only">Note</label>
                            <input type="text" id="deposit_note" name="note" maxlength="255" placeholder="Note (optional)"
                                   value="<?= Html::e($isDepositOld ? (string) ($old['note'] ?? '') : '') ?>"
                                   class="block h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        </div>
                    </div>
                </form>
            <?php endif; ?>

            <?php if ($depositItems === []): ?>
                <div class="rounded-lg border border-dashed border-slate-200 py-8 text-center text-sm text-slate-500">
                    No deposits recorded yet.
                </div>
            <?php else: ?>
                <ul class="divide-y divide-slate-100">
                    <?php foreach ($depositItems as $dep): ?>
                        <?php $depId = (int) $dep['id']; ?>
                        <li class="py-3.5 space-y-2 text-sm">
                            <div class="flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="font-medium text-slate-900 truncate">
                                            <?= Html::e($dep['member_name']) ?>
                                        </p>
                                        <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-medium text-emerald-700">Active</span>
                                        <?php if (!empty($dep['payment_method'])): ?>
                                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600">
                                                <?= Html::e((string) $dep['payment_method']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-500 truncate">
                                        <?= Html::e(Html::date((string) $dep['deposit_date'])) ?>
                                        <?php if (!empty($dep['note'])): ?>
                                            &middot; <?= Html::e((string) $dep['note']) ?>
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

        <!-- Individual Charges -->
        <section class="sm-card p-5 sm:p-6 space-y-5" aria-labelledby="individual-expenses-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="individual-expenses-heading" class="text-base font-semibold text-slate-900">
                    Individual Charges
                </h2>
                <div class="inline-flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-1.5 text-xs border border-slate-200">
                    <span class="text-slate-500"><?= $isAdmin ? 'Total' : 'Your Charges' ?></span>
                    <span class="font-semibold tabular-nums <?= ($isAdmin ? (int) ($individualData['total_cents'] ?? 0) : (int) ($individualData['my_total_cents'] ?? 0)) > 0 ? 'text-rose-700' : 'text-slate-900' ?>">
                        <?= Html::e(Money::format($isAdmin ? (int) ($individualData['total_cents'] ?? 0) : (int) ($individualData['my_total_cents'] ?? 0), $currency)) ?>
                    </span>
                </div>
            </div>

            <?php if ($isAdmin && !$isGroupClosed): ?>
                <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/individual-expenses')) ?>" class="space-y-3 rounded-lg border border-slate-200 bg-slate-50/60 p-4">
                    <?= Html::csrfField() ?>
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

            <!-- Clean Search Bar -->
            <form method="GET" action="<?= Html::e(Url::to($groupUrl)) ?>" class="flex items-center gap-2">
                <?php if ($selectedPeriodId !== null): ?>
                    <input type="hidden" name="period_id" value="<?= $selectedPeriodId ?>">
                <?php endif; ?>
                <div class="relative flex-1">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <circle cx="11" cy="11" r="8"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35"/>
                    </svg>
                    <label for="filter_q" class="sr-only">Search expenses</label>
                    <input type="search" id="filter_q" name="q"
                           value="<?= Html::e($filters['q'] ?? '') ?>"
                           placeholder="Search expenses..."
                           class="block h-10 w-full rounded-lg border border-slate-200 bg-slate-50/50 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <button type="submit"
                        class="inline-flex h-10 items-center justify-center rounded-lg bg-slate-900 px-4 text-sm font-medium text-white hover:bg-slate-800">
                    Search
                </button>
                <?php if ($hasFilters): ?>
                    <a href="<?= Html::e(Url::to($groupUrl . ($selectedPeriodId !== null ? '?period_id=' . $selectedPeriodId : ''))) ?>#transactions"
                       class="inline-flex h-10 items-center justify-center rounded-lg border border-slate-200 px-3 text-sm font-medium text-slate-600 hover:bg-slate-50">
                        Clear
                    </a>
                <?php endif; ?>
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

        </div>
    </div><!-- /tab-panel-transactions -->

    <!-- TAB 3: MEMBERS -->
    <div id="tab-panel-members" role="tabpanel" aria-labelledby="tab-btn-members" data-tab-panel="members" hidden class="hidden grid gap-6 lg:grid-cols-3">
        <!-- Members Card (2 cols) + Balances Card (1 col) -->
        <div class="lg:col-span-2 sm-card p-5 sm:p-6 space-y-5" aria-labelledby="members-heading">
            <div class="flex items-center justify-between">
                <h2 id="members-heading" class="text-base font-semibold text-slate-900">Members</h2>
            </div>

            <?php if ($isAdmin && !$isGroupClosed): ?>
                <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/members')) ?>" data-add-member novalidate class="space-y-2.5 rounded-lg border border-slate-200 bg-slate-50/60 p-4">
                    <?= Html::csrfField() ?>
                    <div class="grid gap-2.5 sm:grid-cols-12">
                        <div class="sm:col-span-6">
                            <label for="member_email" class="block text-xs font-medium text-slate-700">Email</label>
                            <input type="email" id="member_email" name="email" required maxlength="255" autocomplete="off"
                                   value="<?= Html::e($old['email'] ?? '') ?>"
                                   aria-invalid="<?= isset($errors['email']) ? 'true' : 'false' ?>"
                                   aria-describedby="member_email_error"
                                   placeholder="friend@example.com"
                                   class="mt-1 block h-9 w-full min-w-0 rounded-lg border bg-white px-3 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= isset($errors['email']) ? 'border-rose-500' : 'border-slate-200 focus:border-indigo-500' ?>">
                        </div>
                        <div class="sm:col-span-4">
                            <label for="member_effective_from" class="block text-xs font-medium text-slate-700">Join date</label>
                            <input type="date" id="member_effective_from" name="effective_from"
                                   min="<?= Html::e((string) ($group['start_date'] ?? '')) ?>"
                                   value="<?= Html::e((string) ($old['effective_from'] ?? date('Y-m-d'))) ?>"
                                   class="mt-1 block h-9 w-full rounded-lg border bg-white px-2.5 text-xs text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= isset($errors['effective_from']) ? 'border-rose-500' : 'border-slate-200' ?>">
                        </div>
                        <div class="sm:col-span-2 flex items-end">
                            <button type="submit"
                                    class="inline-flex h-9 w-full shrink-0 items-center justify-center rounded-lg bg-indigo-600 px-3 text-xs font-medium text-white shadow-sm hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 disabled:opacity-50">
                                Add
                            </button>
                        </div>
                    </div>
                    <?php if (isset($errors['effective_from'])): ?>
                        <p class="text-xs text-rose-700"><?= Html::e($errors['effective_from']) ?></p>
                    <?php endif; ?>
                    <p id="member_email_error" class="text-xs text-rose-700 <?= isset($errors['email']) ? '' : 'hidden' ?>">
                        <?= Html::e($errors['email'] ?? '') ?>
                    </p>
                    <p data-add-member-status role="status" class="hidden text-xs text-emerald-700"></p>
                </form>
            <?php endif; ?>

            <ul class="divide-y divide-slate-100" data-member-list>
                <?php foreach ($members as $member): ?>
                    <?php
                    $memberId = (int) $member['user_id'];
                    $isSelf = $memberId === $currentUserId;
                    $memberUrl = $groupUrl . '/members/' . $memberId;
                    ?>
                    <li class="flex items-center justify-between gap-3 py-3.5">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-xs font-semibold text-indigo-700" aria-hidden="true">
                                <?= Html::e(Html::initials((string) $member['full_name'])) ?>
                            </span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="truncate text-sm font-medium text-slate-900">
                                        <?= Html::e($member['full_name']) ?><?= $isSelf ? ' <span class="font-normal text-slate-400">(you)</span>' : '' ?>
                                    </p>
                                    <?= $badge((string) $member['role']) ?>
                                </div>
                                <p class="truncate text-xs text-slate-500">
                                    <?= Html::e($member['email']) ?>
                                    <?php if (!empty($member['effective_from'])): ?>
                                        &middot; Joined <?= Html::e((string) $member['effective_from']) ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                        </div>

                        <?php if ($isAdmin && !$isSelf && !$isGroupClosed): ?>
                            <details class="relative shrink-0">
                                <summary aria-label="Member actions"
                                         class="list-none cursor-pointer inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 hover:bg-slate-50 hover:text-slate-900">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="1.75"/><circle cx="12" cy="12" r="1.75"/><circle cx="12" cy="19" r="1.75"/></svg>
                                </summary>
                                <div class="absolute right-0 z-20 mt-1.5 w-40 rounded-lg border border-slate-200 bg-white p-1.5 shadow-lg space-y-1">
                                    <form method="POST" action="<?= Html::e(Url::to($memberUrl . '/role')) ?>">
                                        <?= Html::csrfField() ?>
                                        <?php if ($member['role'] === 'admin'): ?>
                                            <input type="hidden" name="role" value="member">
                                            <button type="submit" class="flex w-full items-center rounded-md px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 hover:bg-slate-50">Make member</button>
                                        <?php else: ?>
                                            <input type="hidden" name="role" value="admin">
                                            <button type="submit" class="flex w-full items-center rounded-md px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 hover:bg-slate-50">Make admin</button>
                                        <?php endif; ?>
                                    </form>
                                    <form method="POST" action="<?= Html::e(Url::to($memberUrl . '/remove')) ?>"
                                          data-confirm="Remove <?= Html::e($member['full_name']) ?> from this group? Their past expenses and deposits are kept.">
                                        <?= Html::csrfField() ?>
                                        <button type="submit" class="flex w-full items-center rounded-md px-2.5 py-1.5 text-left text-xs font-medium text-rose-600 hover:bg-rose-50">Remove</button>
                                    </form>
                                </div>
                            </details>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>

            <?php if ($membershipHistory !== []): ?>
                <details class="border-t border-slate-200 pt-3">
                    <summary class="cursor-pointer text-xs font-medium text-slate-600 hover:text-slate-900">
                        Membership history (<?= count($membershipHistory) ?>)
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
                    <li class="flex items-center justify-between gap-3 py-3.5">
                        <div class="flex min-w-0 items-center gap-3">
                            <span data-field="initials" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-xs font-semibold text-indigo-700" aria-hidden="true"></span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p data-field="full_name" class="truncate text-sm font-medium text-slate-900"></p>
                                    <?= $badge('member') ?>
                                </div>
                                <p data-field="email" class="truncate text-xs text-slate-500"></p>
                                <p data-field="effective_from" class="truncate text-[11px] text-slate-400"></p>
                            </div>
                        </div>
                        <details class="relative shrink-0">
                            <summary aria-label="Member actions"
                                     class="list-none cursor-pointer inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 hover:bg-slate-50 hover:text-slate-900">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="1.75"/><circle cx="12" cy="12" r="1.75"/><circle cx="12" cy="19" r="1.75"/></svg>
                            </summary>
                            <div class="absolute right-0 z-20 mt-1.5 w-40 rounded-lg border border-slate-200 bg-white p-1.5 shadow-lg space-y-1">
                                <form method="POST" data-action-template="<?= Html::e(Url::to($groupUrl . '/members/__USER_ID__/role')) ?>">
                                    <?= Html::csrfField() ?>
                                    <input type="hidden" name="role" value="admin">
                                    <button type="submit" class="flex w-full items-center rounded-md px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 hover:bg-slate-50">Make admin</button>
                                </form>
                                <form method="POST" data-action-template="<?= Html::e(Url::to($groupUrl . '/members/__USER_ID__/remove')) ?>"
                                      data-confirm="Remove this member from the group? Their past expenses and deposits are kept.">
                                    <?= Html::csrfField() ?>
                                    <button type="submit" class="flex w-full items-center rounded-md px-2.5 py-1.5 text-left text-xs font-medium text-rose-600 hover:bg-rose-50">Remove</button>
                                </form>
                            </div>
                        </details>
                    </li>
                </template>
            <?php endif; ?>
        </div>

        <!-- Balances Card (1 col) -->
        <aside class="space-y-6">
        <section class="sm-card p-5 sm:p-6 space-y-4" aria-labelledby="balances-heading">
            <div class="flex items-center justify-between">
                <h2 id="balances-heading" class="text-base font-semibold text-slate-900">Balances</h2>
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
                        Balanced
                    </span>
                <?php endif; ?>
            </div>

            <div class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-xs">
                <span class="font-medium text-slate-600">Available Balance</span>
                <span class="font-semibold tabular-nums <?= $statGroupBal >= 0 ? 'text-emerald-700' : 'text-rose-700' ?>">
                    <?= Html::e(Money::format($statGroupBal, $currency)) ?>
                </span>
            </div>

            <?php if ($pairwiseDebts === []): ?>
                <p class="text-xs text-slate-500">No direct out-of-pocket balances.</p>
            <?php else: ?>
                <ul class="divide-y divide-slate-100">
                    <?php foreach ($pairwiseDebts as $debt): ?>
                        <?php
                        $iOwe = (int) $debt['from_user_id'] === $currentUserId;
                        $owedToMe = (int) $debt['to_user_id'] === $currentUserId;
                        $debtAmount = Money::format((int) $debt['amount_cents'], $currency);
                        ?>
                        <li class="flex items-center justify-between gap-3 py-2.5 text-sm">
                            <div class="min-w-0">
                                <?php if ($iOwe): ?>
                                    <p class="text-slate-900">You owe <span class="font-medium"><?= Html::e($debt['to_name']) ?></span></p>
                                    <p class="text-xs font-semibold tabular-nums text-rose-700"><?= Html::e($debtAmount) ?></p>
                                <?php elseif ($owedToMe): ?>
                                    <p class="text-slate-900"><span class="font-medium"><?= Html::e($debt['from_name']) ?></span> owes you</p>
                                    <p class="text-xs font-semibold tabular-nums text-emerald-700"><?= Html::e($debtAmount) ?></p>
                                <?php else: ?>
                                    <p class="text-slate-700"><?= Html::e($debt['from_name']) ?> owes <?= Html::e($debt['to_name']) ?></p>
                                    <p class="text-xs font-medium tabular-nums text-slate-600"><?= Html::e($debtAmount) ?></p>
                                <?php endif; ?>
                            </div>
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
        </aside>
    </div><!-- /tab-panel-members -->
</section>
