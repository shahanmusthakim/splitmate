<?php

use App\Core\Url;
use App\Core\View;
use App\Helpers\Html;

/** @var array<string, mixed> $group */
/** @var array<string, string> $errors */
/** @var array<string, string> $old */
$groupId = (int) $group['id'];
$isClosed = ($group['status'] ?? 'active') === 'closed';
$groupTypeLabel = ($group['group_type'] ?? 'one_time') === 'monthly' ? 'Monthly Group' : 'One-Time Group';
$values = [
    'name'        => $old['name'] ?? (string) $group['name'],
    'description' => $old['description'] ?? (string) ($group['description'] ?? ''),
    'end_date'    => $old['end_date'] ?? (string) ($group['end_date'] ?? ''),
];
?>
<section class="mx-auto max-w-lg px-4 py-8 sm:px-6 space-y-4">
    <nav aria-label="Breadcrumb" class="text-sm text-slate-500">
        <a href="<?= Html::e(Url::to('/groups')) ?>" class="hover:text-slate-700 hover:underline">Groups</a>
        <span aria-hidden="true">/</span>
        <a href="<?= Html::e(Url::to('/groups/' . $groupId)) ?>" class="hover:text-slate-700 hover:underline"><?= Html::e($group['name']) ?></a>
        <span aria-hidden="true">/</span>
        <span class="text-slate-700">Edit</span>
    </nav>

    <div class="rounded-xl border border-slate-200 bg-white p-6 sm:p-8 space-y-6">
        <div class="space-y-1">
            <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Edit group</h1>
            <p class="text-sm text-slate-500">
                <?= Html::e($groupTypeLabel) ?> &middot; Currency: <?= Html::e($group['currency_code']) ?>
                &middot; Started <?= Html::e((string) ($group['start_date'] ?? '')) ?>
            </p>
        </div>

        <?php if ($isClosed): ?>
            <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
                This group is currently <strong>closed</strong> and read-only. Reopen it below before editing details.
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= Html::e(Url::to('/groups/' . $groupId)) ?>" data-group-form novalidate class="space-y-4">
            <?= Html::csrfField() ?>

            <?php View::partial('partials/group-form', ['errors' => $errors, 'values' => $values]); ?>

            <div class="flex flex-col-reverse gap-3 pt-2 sm:flex-row sm:justify-end">
                <a href="<?= Html::e(Url::to('/groups/' . $groupId)) ?>"
                   class="inline-flex h-10 items-center justify-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    Cancel
                </a>
                <button type="submit"
                        <?= $isClosed ? 'disabled' : '' ?>
                        class="inline-flex h-10 items-center justify-center rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">
                    Save changes
                </button>
            </div>
        </form>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-6 sm:p-8 space-y-4">
        <?php if ($isClosed): ?>
            <div class="space-y-1">
                <h2 class="text-lg font-semibold text-slate-900">Reopen group</h2>
                <p class="text-sm text-slate-600">
                    Reopening restores financial operations (adding deposits, expenses, individual bills, or members).
                </p>
            </div>
            <form method="POST" action="<?= Html::e(Url::to('/groups/' . $groupId . '/reopen')) ?>" class="space-y-3">
                <?= Html::csrfField() ?>
                <input type="text" name="reason" maxlength="255" placeholder="Reason for reopening (optional)"
                       class="block h-10 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                <button type="submit"
                        class="inline-flex h-10 items-center justify-center rounded-lg bg-emerald-600 px-4 text-sm font-medium text-white hover:bg-emerald-700">
                    Reopen group
                </button>
            </form>
        <?php else: ?>
            <div class="space-y-1">
                <h2 class="text-lg font-semibold text-slate-900">Close group</h2>
                <p class="text-sm text-slate-600">
                    Closing locks all financial records into read-only mode once an event or cycle ends. You can reopen it later if needed.
                </p>
            </div>
            <form method="POST" action="<?= Html::e(Url::to('/groups/' . $groupId . '/close')) ?>"
                  data-confirm="Close this group? All financial records will become read-only until reopened."
                  class="space-y-3">
                <?= Html::csrfField() ?>
                <input type="text" name="reason" maxlength="255" placeholder="Closing summary note (optional)"
                       class="block h-10 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                <button type="submit"
                        class="inline-flex h-10 items-center justify-center rounded-lg border border-amber-300 bg-amber-50 px-4 text-sm font-medium text-amber-800 hover:bg-amber-100">
                    Close group (Read-only)
                </button>
            </form>
        <?php endif; ?>
    </div>

    <div class="rounded-xl border border-rose-200 bg-white p-6 sm:p-8 space-y-4">
        <div class="space-y-1">
            <h2 class="text-lg font-semibold text-rose-700">Delete group</h2>
            <p class="text-sm text-slate-600">
                This permanently deletes the group, its memberships, and any deposits, expenses, and individual charges recorded in it.
                This cannot be undone.
            </p>
        </div>

        <form method="POST" action="<?= Html::e(Url::to('/groups/' . $groupId . '/delete')) ?>"
              data-delete-group data-group-name="<?= Html::e($group['name']) ?>" class="space-y-3">
            <?= Html::csrfField() ?>
            <div>
                <label for="confirm_name" class="block text-sm font-medium text-slate-700">
                    Type <span class="font-semibold text-slate-900"><?= Html::e($group['name']) ?></span> to confirm
                </label>
                <input type="text" id="confirm_name" name="confirm_name" autocomplete="off"
                       aria-describedby="confirm_name_error"
                       class="mt-1.5 block w-full h-10 rounded-lg border px-3 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-rose-500 <?= isset($errors['confirm_name']) ? 'border-rose-500' : 'border-slate-300' ?>">
                <p id="confirm_name_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['confirm_name']) ? '' : 'hidden' ?>">
                    <?= Html::e($errors['confirm_name'] ?? '') ?>
                </p>
            </div>
            <button type="submit"
                    class="inline-flex h-10 items-center justify-center rounded-lg bg-rose-600 px-4 text-sm font-medium text-white hover:bg-rose-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">
                Delete this group
            </button>
        </form>
    </div>
</section>
