<?php

use App\Core\Url;
use App\Helpers\Html;

/** @var array<string, mixed> $user */
$firstName = explode(' ', trim((string) ($user['full_name'] ?? 'there')))[0] ?: 'there';
?>
<section class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8 space-y-6"
         data-dashboard-root
         data-endpoint="<?= Html::e(Url::to('/api/dashboard')) ?>"
         data-groups-url="<?= Html::e(Url::to('/groups')) ?>"
         data-create-group-url="<?= Html::e(Url::to('/groups/create')) ?>"
         data-settlements-url="<?= Html::e(Url::to('/settlements')) ?>">

    <!-- Header -->
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-slate-900">
                Hello, <?= Html::e($firstName) ?>
            </h1>
            <p class="text-sm text-slate-500">Overview of your shared expenses, balances, and recent activity.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <div class="inline-flex rounded-lg border border-slate-200 bg-white p-0.5" role="group" aria-label="Chart range">
                <button type="button" data-months="6" aria-pressed="true"
                        class="rounded-md bg-indigo-50 px-3 py-1.5 text-xs font-medium text-indigo-700">
                    6 months
                </button>
                <button type="button" data-months="12" aria-pressed="false"
                        class="rounded-md px-3 py-1.5 text-xs font-medium text-slate-600 hover:text-slate-900">
                    12 months
                </button>
            </div>

            <button type="button" data-dashboard-refresh
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 text-xs font-medium text-slate-700 hover:bg-slate-50">
                Refresh
            </button>

            <a href="<?= Html::e(Url::to('/groups/create')) ?>"
               class="inline-flex h-9 items-center rounded-lg bg-indigo-600 px-3.5 text-xs font-medium text-white hover:bg-indigo-700">
                + New group
            </a>
        </div>
    </div>

    <!-- Loading Skeleton -->
    <div data-dashboard-loading class="space-y-6" aria-busy="true" aria-label="Loading dashboard">
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
            <?php for ($i = 0; $i < 5; $i++): ?>
                <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
                    <div class="h-3 w-24 rounded bg-slate-200 animate-pulse motion-reduce:animate-none"></div>
                    <div class="h-8 w-28 rounded bg-slate-200 animate-pulse motion-reduce:animate-none"></div>
                    <div class="h-3 w-20 rounded bg-slate-100 animate-pulse motion-reduce:animate-none"></div>
                </div>
            <?php endfor; ?>
        </div>

        <div class="grid gap-6 lg:grid-cols-12">
            <div class="lg:col-span-7 rounded-xl border border-slate-200 bg-white p-6">
                <div class="h-64 rounded-lg bg-slate-100 animate-pulse motion-reduce:animate-none"></div>
            </div>
            <div class="lg:col-span-5 rounded-xl border border-slate-200 bg-white p-6">
                <div class="h-64 rounded-lg bg-slate-100 animate-pulse motion-reduce:animate-none"></div>
            </div>
        </div>
    </div>

    <!-- Error State -->
    <div data-dashboard-error role="alert"
         class="hidden rounded-xl border border-rose-200 bg-rose-50 p-6 text-center space-y-3">
        <p class="text-sm font-semibold text-rose-700">Could not load your dashboard</p>
        <p data-error-message class="text-sm text-rose-700"></p>
        <button type="button" data-dashboard-retry
                class="inline-flex h-9 items-center rounded-lg bg-rose-600 px-4 text-xs font-medium text-white hover:bg-rose-700">
            Try again
        </button>
    </div>

    <!-- Loaded Content -->
    <div data-dashboard-content class="hidden space-y-6">
        <!-- Stat Cards -->
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
            <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-1">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Total groups</p>
                <p data-stat="total_groups" class="text-2xl sm:text-3xl font-semibold tabular-nums text-slate-900">0</p>
                <p class="text-xs text-slate-500">Active memberships</p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-1">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Paid &amp; Deposited</p>
                <p data-stat="total_paid" class="text-2xl sm:text-3xl font-semibold tabular-nums text-slate-900">$0.00</p>
                <p class="text-xs text-slate-500">Across your groups</p>
            </div>

            <div class="rounded-xl border border-slate-200 border-l-4 border-l-rose-600 bg-white p-5 space-y-1">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">You owe</p>
                <p data-stat="you_owe" class="text-2xl sm:text-3xl font-semibold tabular-nums text-rose-700">$0.00</p>
                <p class="text-xs text-slate-500">Outstanding payable</p>
            </div>

            <div class="rounded-xl border border-slate-200 border-l-4 border-l-emerald-600 bg-white p-5 space-y-1">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Owed to you</p>
                <p data-stat="owed_to_you" class="text-2xl sm:text-3xl font-semibold tabular-nums text-emerald-700">$0.00</p>
                <p class="text-xs text-slate-500">Receivable from members</p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-1 col-span-2 sm:col-span-1">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Fines &amp; Extra Bills</p>
                <p data-stat="my_individual" class="text-2xl sm:text-3xl font-semibold tabular-nums text-amber-700">$0.00</p>
                <p class="text-xs text-slate-500">Your individual charges</p>
            </div>
        </div>

        <!-- Empty No-Groups Banner (shown only when total_groups === 0) -->
        <div data-no-groups-empty class="hidden rounded-xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center space-y-3">
            <h2 class="text-base font-semibold text-slate-900">You're not in any groups yet</h2>
            <p class="text-sm text-slate-500">Create a group to start recording shared expenses and tracking balances.</p>
            <a href="<?= Html::e(Url::to('/groups/create')) ?>"
               class="inline-flex h-10 items-center rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700">
                Create your first group
            </a>
        </div>

        <!-- Charts Row -->
        <div data-analytics-grid class="grid gap-6 lg:grid-cols-12">
            <div class="lg:col-span-7 rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">Monthly expenses</h2>
                        <p class="text-xs text-slate-500">Your share vs. total paid by you</p>
                    </div>
                </div>
                <div data-monthly-chart-wrap class="relative h-64">
                    <canvas id="monthly-expenses-chart" aria-label="Monthly expenses bar chart"></canvas>
                </div>
                <p data-monthly-empty class="hidden py-12 text-center text-sm text-slate-500">
                    No expense data recorded during this period.
                </p>
            </div>

            <div class="lg:col-span-5 rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-4">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Spending by group</h2>
                    <p class="text-xs text-slate-500">Total shared expenses per group</p>
                </div>
                <div data-group-chart-wrap class="relative h-64">
                    <canvas id="group-spending-chart" aria-label="Group spending doughnut chart"></canvas>
                </div>
                <p data-group-empty class="hidden py-12 text-center text-sm text-slate-500">
                    No group expenses recorded yet.
                </p>
            </div>
        </div>

        <!-- Bottom Grid: Balances, Recent Expenses, Recent Settlements, Individual Charges -->
        <div data-activity-grid class="grid gap-6 md:grid-cols-2">
            <!-- Balances Summary -->
            <div class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-semibold text-slate-900">Your balances</h2>
                    <a href="<?= Html::e(Url::to('/groups')) ?>" class="text-xs font-medium text-indigo-600 hover:underline">
                        View groups
                    </a>
                </div>
                <ul data-balances-list class="divide-y divide-slate-200 text-sm"></ul>
                <p data-balances-empty class="hidden py-6 text-center text-sm text-slate-500">
                    All settled up across your groups.
                </p>
            </div>

            <!-- Recent Expenses -->
            <div class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-semibold text-slate-900">Recent expenses</h2>
                    <a href="<?= Html::e(Url::to('/groups')) ?>" class="text-xs font-medium text-indigo-600 hover:underline">
                        All groups
                    </a>
                </div>
                <ul data-recent-expenses class="divide-y divide-slate-200 text-sm"></ul>
                <p data-expenses-empty class="hidden py-6 text-center text-sm text-slate-500">
                    No expenses recorded yet.
                </p>
            </div>

            <!-- Recent Settlements -->
            <div class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-semibold text-slate-900">Recent settlements</h2>
                    <a href="<?= Html::e(Url::to('/settlements')) ?>" class="text-xs font-medium text-indigo-600 hover:underline">
                        View all
                    </a>
                </div>
                <ul data-recent-settlements class="divide-y divide-slate-200 text-sm"></ul>
                <p data-settlements-empty class="hidden py-6 text-center text-sm text-slate-500">
                    No settlements recorded yet.
                </p>
            </div>

            <!-- Personal Fines & Extra Bills -->
            <div class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-semibold text-slate-900">Your fines &amp; extra bills</h2>
                    <a href="<?= Html::e(Url::to('/groups')) ?>" class="text-xs font-medium text-indigo-600 hover:underline">
                        View groups
                    </a>
                </div>
                <ul data-recent-individual class="divide-y divide-slate-200 text-sm"></ul>
                <p data-individual-empty class="hidden py-6 text-center text-sm text-slate-500">
                    No individual fines or extra bills recorded.
                </p>
            </div>
        </div>
    </div>
</section>
