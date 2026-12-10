<?php

use App\Core\Url;
use App\Helpers\Html;
use App\Helpers\Money;

/** @var array<string, mixed> $report */
$group = $report['group'];
$period = $report['period'];
$summary = $report['summary'];
$members = $report['members'];
$deposits = $report['deposits'];
$expenses = $report['expenses'];
$individualExpenses = $report['individual_expenses'];
$isAdmin = (bool) $report['is_admin'];

$groupId = (int) $group['id'];
$periodId = (int) $period['id'];
$currency = (string) ($group['currency_code'] ?? 'USD');
$isClosed = ($period['status'] ?? 'open') === 'closed';
$isPublished = !empty($period['published_at']);
$periodBase = "/groups/{$groupId}/periods/{$periodId}";
?>
<section class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8 space-y-6">
    <nav aria-label="Breadcrumb" class="text-sm text-slate-500">
        <a href="<?= Html::e(Url::to('/groups')) ?>" class="hover:text-slate-700 hover:underline">Groups</a>
        <span aria-hidden="true">/</span>
        <a href="<?= Html::e(Url::to('/groups/' . $groupId)) ?>" class="hover:text-slate-700 hover:underline"><?= Html::e($group['name']) ?></a>
        <span aria-hidden="true">/</span>
        <span class="text-slate-700"><?= Html::e($period['label']) ?></span>
    </nav>

    <!-- Report Header -->
    <div class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">
                        <?= Html::e($period['label']) ?> Financial Report
                    </h1>
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-medium <?= $isClosed ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-700' ?>">
                        <?= $isClosed ? 'Period Closed' : 'Open Cycle' ?>
                    </span>
                    <?php if ($isPublished): ?>
                        <span class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-medium text-indigo-700">
                            Published <?= Html::e(date('M j, Y', strtotime((string) $period['published_at']))) ?>
                        </span>
                    <?php endif; ?>
                </div>
                <p class="text-xs text-slate-500">
                    <?= Html::e($group['name']) ?> &middot; <?= Html::e((string) $period['start_date']) ?> to <?= Html::e((string) $period['end_date']) ?>
                </p>
            </div>

            <?php if ($isAdmin): ?>
                <div class="flex flex-wrap items-center gap-2">
                    <form method="POST" action="<?= Html::e(Url::to($periodBase . '/publish')) ?>">
                        <?= Html::csrfField() ?>
                        <button type="submit"
                                class="inline-flex h-9 items-center rounded-lg bg-indigo-600 px-3.5 text-xs font-medium text-white hover:bg-indigo-700">
                            <?= $isPublished ? 'Republish & Notify Members' : 'Publish Report & Notify Members' ?>
                        </button>
                    </form>

                    <?php if ($isClosed): ?>
                        <form method="POST" action="<?= Html::e(Url::to($periodBase . '/reopen')) ?>">
                            <?= Html::csrfField() ?>
                            <button type="submit"
                                    class="inline-flex h-9 items-center rounded-lg border border-slate-300 bg-white px-3 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                Reopen period
                            </button>
                        </form>
                    <?php else: ?>
                        <form method="POST" action="<?= Html::e(Url::to($periodBase . '/close')) ?>"
                              data-confirm="Close this financial period? New deposits or expenses for <?= Html::e($period['label']) ?> will require reopening it.">
                            <?= Html::csrfField() ?>
                            <button type="submit"
                                    class="inline-flex h-9 items-center rounded-lg border border-amber-300 bg-amber-50 px-3 text-xs font-medium text-amber-800 hover:bg-amber-100">
                                Close period
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <p class="text-xs text-slate-500">Total Deposits</p>
            <p class="mt-1 text-xl font-semibold tabular-nums text-emerald-700">
                <?= Html::e(Money::format((int) $summary['total_deposits_cents'], $currency)) ?>
            </p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <p class="text-xs text-slate-500">Group Expenses</p>
            <p class="mt-1 text-xl font-semibold tabular-nums text-slate-900">
                <?= Html::e(Money::format((int) $summary['total_group_expenses_cents'], $currency)) ?>
            </p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <p class="text-xs text-slate-500">Period Net Balance</p>
            <?php $net = (int) $summary['net_balance_cents']; ?>
            <p class="mt-1 text-xl font-semibold tabular-nums <?= $net >= 0 ? 'text-emerald-700' : 'text-rose-700' ?>">
                <?= Html::e(Money::format($net, $currency)) ?>
            </p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <p class="text-xs text-slate-500"><?= $isAdmin ? 'Individual Charges' : 'Your Individual Charges' ?></p>
            <p class="mt-1 text-xl font-semibold tabular-nums text-rose-700">
                <?= Html::e(Money::format((int) $summary['total_individual_expenses_cents'], $currency)) ?>
            </p>
        </div>
    </div>

    <!-- Member-wise Period Summary (with Late Join / Partial Month Visibility) -->
    <div class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-4">
        <div>
            <h2 class="text-lg font-semibold text-slate-900">Member-wise Breakdown &amp; Membership Window</h2>
            <p class="text-xs text-slate-500">Late joiners and departed members are clearly marked so partial-month participation is visible and never assumed full-month.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-medium text-slate-500">
                    <tr>
                        <th class="px-3 py-2.5">Member</th>
                        <th class="px-3 py-2.5">Membership Window</th>
                        <th class="px-3 py-2.5 text-right">Total Deposit</th>
                        <th class="px-3 py-2.5 text-right">Individual Charges</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if ($members === []): ?>
                        <tr>
                            <td colspan="4" class="px-3 py-6 text-center text-xs text-slate-500">No eligible member records in this period.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($members as $m): ?>
                            <tr>
                                <td class="px-3 py-2.5 font-medium text-slate-900"><?= Html::e($m['full_name']) ?></td>
                                <td class="px-3 py-2.5 text-xs text-slate-600">
                                    <?php if (!empty($m['is_partial_month'])): ?>
                                        <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-800">
                                            Partial (from <?= Html::e((string) $m['effective_from']) ?><?= !empty($m['effective_to']) ? ' to ' . Html::e((string) $m['effective_to']) : '' ?>)
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700">
                                            Full month
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-3 py-2.5 text-right font-medium tabular-nums text-emerald-700">
                                    <?= Html::e(Money::format((int) $m['total_deposit_cents'], $currency)) ?>
                                </td>
                                <td class="px-3 py-2.5 text-right font-medium tabular-nums <?= $m['individual_charges_cents'] !== null ? 'text-rose-700' : 'text-slate-400' ?>">
                                    <?= $m['individual_charges_cents'] !== null
                                        ? Html::e(Money::format((int) $m['individual_charges_cents'], $currency))
                                        : 'Private' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <!-- Period Deposits -->
        <div class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-3">
            <h2 class="text-base font-semibold text-slate-900">Deposits in <?= Html::e($period['label']) ?></h2>
            <?php if ($deposits === []): ?>
                <p class="text-xs text-slate-500 py-4 text-center">No deposits recorded in this period.</p>
            <?php else: ?>
                <ul class="divide-y divide-slate-100 text-sm">
                    <?php foreach ($deposits as $dep): ?>
                        <li class="flex items-center justify-between gap-3 py-2.5">
                            <div class="min-w-0">
                                <p class="font-medium text-slate-900 truncate"><?= Html::e((string) $dep['member_name']) ?></p>
                                <p class="text-xs text-slate-500">
                                    <?= Html::e((string) $dep['deposit_date']) ?>
                                    <?= !empty($dep['payment_method']) ? ' · ' . Html::e((string) $dep['payment_method']) : '' ?>
                                    <?= !empty($dep['note']) ? ' · ' . Html::e((string) $dep['note']) : '' ?>
                                </p>
                            </div>
                            <span class="shrink-0 font-semibold tabular-nums text-emerald-700">
                                +<?= Html::e(Money::format(Money::fromDecimalString((string) $dep['amount']), $currency)) ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <!-- Period Group Expenses -->
        <div class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-3">
            <h2 class="text-base font-semibold text-slate-900">Group Expenses in <?= Html::e($period['label']) ?></h2>
            <?php if ($expenses === []): ?>
                <p class="text-xs text-slate-500 py-4 text-center">No group expenses recorded in this period.</p>
            <?php else: ?>
                <ul class="divide-y divide-slate-100 text-sm">
                    <?php foreach ($expenses as $exp): ?>
                        <li class="flex items-center justify-between gap-3 py-2.5">
                            <div class="min-w-0">
                                <p class="font-medium text-slate-900 truncate"><?= Html::e((string) $exp['description']) ?></p>
                                <p class="text-xs text-slate-500">
                                    <?= Html::e((string) $exp['expense_date']) ?>
                                    &middot; <?= Html::e(ucfirst((string) ($exp['category'] ?? 'other'))) ?>
                                    &middot; Paid by <?= Html::e((string) $exp['paid_by_name']) ?>
                                </p>
                            </div>
                            <span class="shrink-0 font-semibold tabular-nums text-slate-900">
                                <?= Html::e(Money::format(Money::fromDecimalString((string) $exp['amount']), $currency)) ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($individualExpenses !== []): ?>
        <div class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-3">
            <h2 class="text-base font-semibold text-slate-900">Individual Charges &amp; Fines in <?= Html::e($period['label']) ?></h2>
            <ul class="divide-y divide-slate-100 text-sm">
                <?php foreach ($individualExpenses as $ie): ?>
                    <li class="flex items-center justify-between gap-3 py-2.5">
                        <div class="min-w-0">
                            <p class="font-medium text-slate-900 truncate">
                                <?= Html::e((string) $ie['member_name']) ?> &mdash; <?= Html::e((string) $ie['description']) ?>
                            </p>
                            <p class="text-xs text-slate-500">
                                <?= Html::e((string) $ie['expense_date']) ?> &middot; <?= Html::e(ucfirst(str_replace('_', ' ', (string) $ie['expense_type']))) ?>
                            </p>
                        </div>
                        <span class="shrink-0 font-semibold tabular-nums text-rose-700">
                            <?= Html::e(Money::format(Money::fromDecimalString((string) $ie['amount']), $currency)) ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</section>
