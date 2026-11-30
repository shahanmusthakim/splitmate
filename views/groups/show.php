<?php

use App\Core\Url;
use App\Helpers\Html;
use App\Helpers\Money;

/** @var array<string, mixed> $group */
/** @var array<int, array<string, mixed>> $members */
/** @var bool $isAdmin */
/** @var int $currentUserId */
/** @var array<string, mixed> $expensesData */
/** @var array{q?: string, paid_by?: ?int, date_from?: string, date_to?: string} $filters */
/** @var array<string, string> $errors */
/** @var array<string, string> $old */
$groupId = (int) $group['id'];
$groupUrl = '/groups/' . $groupId;
$memberCount = count($members);
$currency = (string) ($group['currency_code'] ?? 'USD');
$expenseItems = $expensesData['items'] ?? [];
$totalExpenses = (int) ($expensesData['total'] ?? 0);
$totalCents = (int) ($expensesData['total_cents'] ?? 0);
$currentPage = (int) ($expensesData['page'] ?? 1);
$totalPages = (int) ($expensesData['total_pages'] ?? 1);
$hasFilters = ($filters['q'] ?? '') !== '' || !empty($filters['paid_by']) || ($filters['date_from'] ?? '') !== '' || ($filters['date_to'] ?? '') !== '';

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
                </div>
                <?php if (!empty($group['description'])): ?>
                    <p class="text-sm text-slate-600 break-words"><?= Html::e($group['description']) ?></p>
                <?php endif; ?>
                <p class="text-xs text-slate-500">
                    <span data-member-count><?= $memberCount ?></span> <span data-member-label><?= $memberCount === 1 ? 'member' : 'members' ?></span>
                    &middot; <?= Html::e($group['currency_code']) ?>
                    &middot; Created <?= Html::e(Html::date($group['created_at'])) ?>
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                <a href="<?= Html::e(Url::to($groupUrl . '/expenses/create')) ?>"
                   class="inline-flex h-10 items-center rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                    + Add expense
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

    <div class="grid gap-6 lg:grid-cols-3">
        <!-- Expenses -->
        <div class="lg:col-span-2 rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-5">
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
                    <label for="filter_paid_by" class="sr-only">Paid by</label>
                    <select id="filter_paid_by" name="paid_by"
                            class="block h-9 w-full rounded-lg border border-slate-300 bg-white px-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">All payers</option>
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
                                        &middot; Paid by <span class="font-medium text-slate-700"><?= Html::e($expense['paid_by_name']) ?></span>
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

        <!-- Members -->
        <aside class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-4" aria-labelledby="members-heading">
            <h2 id="members-heading" class="text-lg font-semibold text-slate-900">Members</h2>

            <?php if ($isAdmin): ?>
                <form method="POST" action="<?= Html::e(Url::to($groupUrl . '/members')) ?>" data-add-member novalidate class="space-y-2">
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

            <?php if ($isAdmin): ?>
                <!-- Row cloned by groups.js after a member is added via Fetch. __USER_ID__ is replaced in JS. -->
                <template id="member-row-template">
                    <li class="py-3 space-y-2">
                        <div class="flex items-center gap-3">
                            <span data-field="initials" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-semibold text-slate-700" aria-hidden="true"></span>
                            <div class="min-w-0 flex-1">
                                <p data-field="full_name" class="truncate text-sm font-medium text-slate-900"></p>
                                <p data-field="email" class="truncate text-xs text-slate-500"></p>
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
        </aside>
    </div>
</section>
