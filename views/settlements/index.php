<?php

use App\Core\Url;
use App\Helpers\Html;
use App\Helpers\Money;

/** @var array<int, array<string, mixed>> $groups */
/** @var array<int, array<string, mixed>> $settlements */
/** @var int $currentUserId */
/** @var array{group_id: ?int, direction: string} $filters */

$hasFilters = !empty($filters['group_id']) || ($filters['direction'] ?? 'all') !== 'all';

$statusBadge = static function (string $status): string {
    return $status === 'confirmed'
        ? '<span class="inline-flex rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">Confirmed</span>'
        : '<span class="inline-flex rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700">Pending</span>';
};
?>
<section class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8 space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Settlement History</h1>
            <p class="text-sm text-slate-500">All recorded payments across your groups.</p>
        </div>
        <a href="<?= Html::e(Url::to('/groups')) ?>"
           class="inline-flex h-10 w-fit items-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-700 hover:bg-slate-50">
            View groups
        </a>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-5">
        <form method="GET" action="<?= Html::e(Url::to('/settlements')) ?>" class="grid gap-3 sm:grid-cols-12">
            <div class="sm:col-span-5">
                <label for="filter_group" class="block text-xs font-medium uppercase tracking-wide text-slate-500 mb-1">Group</label>
                <select id="filter_group" name="group_id"
                        class="block h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">All groups</option>
                    <?php foreach ($groups as $g): ?>
                        <?php $gid = (int) $g['id']; ?>
                        <option value="<?= $gid ?>" <?= ($filters['group_id'] ?? null) === $gid ? 'selected' : '' ?>>
                            <?= Html::e($g['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="sm:col-span-4">
                <label for="filter_direction" class="block text-xs font-medium uppercase tracking-wide text-slate-500 mb-1">Direction</label>
                <select id="filter_direction" name="direction"
                        class="block h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="all" <?= ($filters['direction'] ?? 'all') === 'all' ? 'selected' : '' ?>>All settlements</option>
                    <option value="paid" <?= ($filters['direction'] ?? 'all') === 'paid' ? 'selected' : '' ?>>Paid by me</option>
                    <option value="received" <?= ($filters['direction'] ?? 'all') === 'received' ? 'selected' : '' ?>>Paid to me</option>
                </select>
            </div>

            <div class="sm:col-span-3 flex items-end gap-2">
                <button type="submit"
                        class="inline-flex h-10 flex-1 items-center justify-center rounded-lg bg-slate-900 px-4 text-sm font-medium text-white hover:bg-slate-800">
                    Apply
                </button>
                <?php if ($hasFilters): ?>
                    <a href="<?= Html::e(Url::to('/settlements')) ?>"
                       class="inline-flex h-10 items-center justify-center rounded-lg border border-slate-300 px-3 text-sm font-medium text-slate-600 hover:bg-slate-50">
                        Clear
                    </a>
                <?php endif; ?>
            </div>
        </form>

        <?php if ($settlements === []): ?>
            <div class="rounded-lg border border-dashed border-slate-300 px-6 py-12 text-center space-y-2">
                <p class="text-sm font-medium text-slate-900">
                    <?= $hasFilters ? 'No matching settlements' : 'No settlements yet' ?>
                </p>
                <p class="text-sm text-slate-500">
                    <?= $hasFilters
                        ? 'Try changing the group or direction filter.'
                        : 'Open a group with outstanding balances to record a settlement.' ?>
                </p>
            </div>
        <?php else: ?>
            <!-- Desktop Table -->
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs font-medium uppercase tracking-wide text-slate-500">
                        <tr>
                            <th scope="col" class="py-3 pr-4">Date</th>
                            <th scope="col" class="py-3 pr-4">Group</th>
                            <th scope="col" class="py-3 pr-4">Payment</th>
                            <th scope="col" class="py-3 pr-4">Status</th>
                            <th scope="col" class="py-3 text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        <?php foreach ($settlements as $s): ?>
                            <?php
                            $paidByMe = (int) $s['paid_by'] === $currentUserId;
                            $paidToMe = (int) $s['paid_to'] === $currentUserId;
                            $cents = Money::fromDecimalString((string) $s['amount']);
                            $fromLabel = $paidByMe ? 'You' : (string) $s['paid_by_name'];
                            $toLabel = $paidToMe ? 'you' : (string) $s['paid_to_name'];
                            ?>
                            <tr class="hover:bg-slate-50">
                                <td class="py-3.5 pr-4 whitespace-nowrap text-slate-500">
                                    <?= Html::e(Html::date((string) $s['settlement_date'])) ?>
                                </td>
                                <td class="py-3.5 pr-4">
                                    <a href="<?= Html::e(Url::to('/groups/' . (int) $s['group_id'])) ?>"
                                       class="font-medium text-indigo-600 hover:underline">
                                        <?= Html::e($s['group_name']) ?>
                                    </a>
                                </td>
                                <td class="py-3.5 pr-4 text-slate-900">
                                    <span class="font-medium"><?= Html::e($fromLabel) ?></span>
                                    paid
                                    <span class="font-medium"><?= Html::e($toLabel) ?></span>
                                </td>
                                <td class="py-3.5 pr-4">
                                    <?= $statusBadge((string) $s['status']) ?>
                                </td>
                                <td class="py-3.5 text-right font-semibold tabular-nums text-slate-900">
                                    <?= Html::e(Money::format($cents, (string) $s['currency_code'])) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Stacked List -->
            <ul class="divide-y divide-slate-200 md:hidden">
                <?php foreach ($settlements as $s): ?>
                    <?php
                    $paidByMe = (int) $s['paid_by'] === $currentUserId;
                    $paidToMe = (int) $s['paid_to'] === $currentUserId;
                    $cents = Money::fromDecimalString((string) $s['amount']);
                    $fromLabel = $paidByMe ? 'You' : (string) $s['paid_by_name'];
                    $toLabel = $paidToMe ? 'you' : (string) $s['paid_to_name'];
                    ?>
                    <li class="py-3.5 space-y-1.5">
                        <div class="flex items-start justify-between gap-3">
                            <p class="text-sm font-medium text-slate-900">
                                <?= Html::e($fromLabel) ?> paid <?= Html::e($toLabel) ?>
                            </p>
                            <span class="shrink-0 text-sm font-semibold tabular-nums text-slate-900">
                                <?= Html::e(Money::format($cents, (string) $s['currency_code'])) ?>
                            </span>
                        </div>
                        <div class="flex items-center justify-between text-xs text-slate-500">
                            <span>
                                <a href="<?= Html::e(Url::to('/groups/' . (int) $s['group_id'])) ?>" class="text-indigo-600 hover:underline">
                                    <?= Html::e($s['group_name']) ?>
                                </a>
                                &middot; <?= Html::e(Html::date((string) $s['settlement_date'])) ?>
                            </span>
                            <?= $statusBadge((string) $s['status']) ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>
