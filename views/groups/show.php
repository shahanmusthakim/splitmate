<?php

use App\Core\Url;
use App\Helpers\Html;
use App\Helpers\Money;

/** @var array<string, mixed> $group */
/** @var array<int, array<string, mixed>> $members */
/** @var bool $isAdmin */
/** @var int $currentUserId */
/** @var array<string, mixed> $expensesData */
/** @var array{q?: string, paid_by?: int|string|null, date_from?: string, date_to?: string} $filters */
/** @var array<string, mixed> $balancesSummary */
/** @var array<int, array<string, mixed>> $groupSettlements */
/** @var array{items: array<int, array<string, mixed>>, summary: array<string, int>} $depositsData */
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
$expenseItems = $expensesData['items'] ?? [];
$totalExpenses = (int) ($expensesData['total'] ?? 0);
$totalCents = (int) ($expensesData['total_cents'] ?? 0);
$currentPage = (int) ($expensesData['page'] ?? 1);
$totalPages = (int) ($expensesData['total_pages'] ?? 1);
$hasFilters = ($filters['q'] ?? '') !== '' || !empty($filters['paid_by']) || ($filters['date_from'] ?? '') !== '' || ($filters['date_to'] ?? '') !== '';
$userOwes = $balancesSummary['user_owes'] ?? [];
$pairwiseDebts = $balancesSummary['pairwise_debts'] ?? [];
$memberBalances = $balancesSummary['members'] ?? [];
$myNetCents = (int) ($balancesSummary['current_user_net_cents'] ?? 0);
$poolSummary = $depositsData['summary'] ?? ['total_deposits_cents' => 0, 'total_pool_expenses_cents' => 0, 'available_cents' => 0];
$poolBalanceCents = (int) ($poolSummary['available_cents'] ?? 0);
$totalDepositsCents = (int) ($poolSummary['total_deposits_cents'] ?? 0);
$totalPoolExpensesCents = (int) ($poolSummary['total_pool_expenses_cents'] ?? 0);
$depositItems = $depositsData['items'] ?? [];

$pageUrl = static function (int $targetPage) use ($groupUrl, $filters): string {
    $params = array_filter([
        'q'         => $filters['q'] ?? '',
        'paid_by'   => $filters['paid_by'] ?? '',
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
                <?php if ($userOwes !== []): ?>
                    <button type="button"
                            data-open-settle
                            class="inline-flex h-10 items-center rounded-lg border border-indigo-200 bg-indigo-50 px-4 text-sm font-medium text-indigo-700 hover:bg-indigo-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                        Settle up
                    </button>
                <?php endif; ?>
                <a href="<?= Html::e(Url::to($groupUrl . '/expenses/create')) ?>"
                   class="inline-flex h-10 items-center rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                    + Add expense
                </a>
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
    <?php endif; ?>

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

            <?php if ($isAdmin): ?>
                <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/deposits')) ?>" class="space-y-3 rounded-lg border border-slate-200 p-4">
                    <?= Html::csrfField() ?>
                    <h3 class="text-sm font-semibold text-slate-900">Record member deposit (Admin only)</h3>
                    <div class="grid gap-3 sm:grid-cols-12">
                        <div class="sm:col-span-4">
                            <label for="deposit_user_id" class="block text-xs font-medium text-slate-700">Member <span class="text-rose-600">*</span></label>
                            <select id="deposit_user_id" name="user_id" required
                                    class="mt-1 block h-9 w-full rounded-lg border bg-white px-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= isset($errors['user_id']) ? 'border-rose-500' : 'border-slate-300' ?>">
                                <?php foreach ($members as $member): ?>
                                    <?php $mid = (int) $member['user_id']; ?>
                                    <option value="<?= $mid ?>" <?= ((int) ($old['user_id'] ?? $currentUserId)) === $mid ? 'selected' : '' ?>>
                                        <?= Html::e($member['full_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (isset($errors['user_id'])): ?>
                                <p class="mt-1 text-xs text-rose-700"><?= Html::e($errors['user_id']) ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="sm:col-span-3">
                            <label for="deposit_amount" class="block text-xs font-medium text-slate-700">Amount (<?= Html::e($currency) ?>) <span class="text-rose-600">*</span></label>
                            <input type="text" id="deposit_amount" name="amount" required inputmode="decimal" autocomplete="off" placeholder="0.00"
                                   value="<?= Html::e((string) ($old['amount'] ?? '')) ?>"
                                   class="mt-1 block h-9 w-full rounded-lg border px-2.5 text-right text-sm tabular-nums text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= isset($errors['amount']) ? 'border-rose-500' : 'border-slate-300' ?>">
                            <?php if (isset($errors['amount'])): ?>
                                <p class="mt-1 text-xs text-rose-700"><?= Html::e($errors['amount']) ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="sm:col-span-3">
                            <label for="deposit_date" class="block text-xs font-medium text-slate-700">Date <span class="text-rose-600">*</span></label>
                            <input type="date" id="deposit_date" name="deposit_date" required
                                   value="<?= Html::e((string) ($old['deposit_date'] ?? date('Y-m-d'))) ?>"
                                   class="mt-1 block h-9 w-full rounded-lg border px-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= isset($errors['deposit_date']) ? 'border-rose-500' : 'border-slate-300' ?>">
                            <?php if (isset($errors['deposit_date'])): ?>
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
                    <div>
                        <label for="deposit_note" class="sr-only">Note (optional)</label>
                        <input type="text" id="deposit_note" name="note" maxlength="255" placeholder="Optional note (e.g. Monthly pool contribution)"
                               value="<?= Html::e((string) ($old['note'] ?? '')) ?>"
                               class="block h-9 w-full rounded-lg border border-slate-300 px-3 text-xs text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                </form>
            <?php else: ?>
                <p class="text-xs text-slate-500">Only group admins can record or remove member deposits.</p>
            <?php endif; ?>

            <?php if ($depositItems === []): ?>
                <p class="text-sm text-slate-500">No deposits recorded in this group yet.</p>
            <?php else: ?>
                <ul class="divide-y divide-slate-200">
                    <?php foreach ($depositItems as $dep): ?>
                        <li class="flex items-center justify-between gap-3 py-2.5 text-sm">
                            <div class="min-w-0">
                                <p class="font-medium text-slate-900 truncate">
                                    <?= Html::e($dep['member_name']) ?> deposited
                                </p>
                                <p class="text-xs text-slate-500 truncate">
                                    <?= Html::e(Html::date((string) $dep['deposit_date'])) ?>
                                    <?php if (!empty($dep['note'])): ?>
                                        &middot; <?= Html::e((string) $dep['note']) ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <div class="flex items-center gap-3 shrink-0">
                                <span class="font-semibold tabular-nums text-emerald-700">
                                    +<?= Html::e(Money::format((int) $dep['amount_cents'], $currency)) ?>
                                </span>
                                <?php if ($isAdmin): ?>
                                    <form method="POST"
                                          action="<?= Html::e(Url::to($groupUrl . '/deposits/' . (int) $dep['id'] . '/delete')) ?>"
                                          data-confirm="Remove this deposit of <?= Html::e(Money::format((int) $dep['amount_cents'], $currency)) ?>?">
                                        <?= Html::csrfField() ?>
                                        <button type="submit" class="<?= $smallButton ?> text-rose-700 hover:bg-rose-50">
                                            Delete
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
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
                <div class="sm:col-span-5">
                    <label for="filter_q" class="sr-only">Search description</label>
                    <input type="search" id="filter_q" name="q"
                           value="<?= Html::e($filters['q'] ?? '') ?>"
                           placeholder="Search expenses..."
                           class="block h-9 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <div class="sm:col-span-3">
                    <label for="filter_paid_by" class="sr-only">Paid from / by</label>
                    <select id="filter_paid_by" name="paid_by"
                            class="block h-9 w-full rounded-lg border border-slate-300 bg-white px-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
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
                        <a href="<?= Html::e(Url::to($groupUrl)) ?>"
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
                            : 'Add the first shared expense to split it equally among members.' ?>
                    </p>
                    <?php if (!$hasFilters): ?>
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
                        ?>
                        <li class="py-4 space-y-2" data-expense-row="<?= $expenseId ?>">
                            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                <div class="min-w-0 space-y-1">
                                    <p class="text-sm font-semibold text-slate-900 break-words">
                                        <?= Html::e($expense['description']) ?>
                                    </p>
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

                            <?php if (!empty($expense['can_manage'])): ?>
                                <div class="flex flex-wrap gap-2 pt-1">
                                    <a href="<?= Html::e(Url::to($groupUrl . '/expenses/' . $expenseId . '/edit')) ?>"
                                       class="<?= $smallButton ?> border border-slate-300 bg-white text-slate-700 hover:bg-slate-50">
                                        Edit
                                    </a>
                                    <form method="POST"
                                          action="<?= Html::e(Url::to($groupUrl . '/expenses/' . $expenseId . '/delete')) ?>"
                                          data-delete-expense="<?= $expenseId ?>"
                                          data-expense-title="<?= Html::e($expense['description']) ?>">
                                        <?= Html::csrfField() ?>
                                        <button type="submit"
                                                class="<?= $smallButton ?> text-rose-700 hover:bg-rose-50 disabled:opacity-50">
                                            Delete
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
                        $canSettle = $iOwe && !empty(array_filter(
                            $members,
                            static fn (array $m): bool => (int) $m['user_id'] === (int) $debt['to_user_id']
                        ));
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

                        <?php if ($isAdmin && !$isSelf): ?>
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

<?php if ($userOwes !== []): ?>
<!-- Record Settlement Modal -->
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

            <div data-settle-alert role="alert" class="hidden rounded-lg border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-700"></div>

            <div>
                <label for="settle_paid_to" class="block text-sm font-medium text-slate-700">
                    Pay to <span class="text-rose-600" aria-hidden="true">*</span>
                </label>
                <select id="settle_paid_to" name="paid_to" required
                        aria-describedby="settle_paid_to_error"
                        class="mt-1.5 block h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <?php foreach ($userOwes as $debt): ?>
                        <?php $cents = (int) $debt['amount_cents']; ?>
                        <option value="<?= (int) $debt['to_user_id'] ?>"
                                data-max-cents="<?= $cents ?>"
                                data-name="<?= Html::e($debt['to_name']) ?>">
                            <?= Html::e($debt['to_name']) ?> (you owe <?= Html::e(Money::format($cents, $currency)) ?>)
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
