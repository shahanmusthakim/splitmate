<?php

use App\Core\Url;
use App\Core\View;
use App\Helpers\Html;

/** @var array<string, string> $errors */
/** @var array<string, string> $old */
/** @var array<int, string> $currencies */
$selectedCurrency = $old['currency_code'] ?? 'USD';
$selectedType = $old['group_type'] ?? 'one_time';
$startDateValue = $old['start_date'] ?? date('Y-m-d');
?>
<section class="mx-auto max-w-lg px-4 py-8 sm:px-6 space-y-4">
    <nav aria-label="Breadcrumb" class="text-sm text-slate-500">
        <a href="<?= Html::e(Url::to('/groups')) ?>" class="hover:text-slate-700 hover:underline">Groups</a>
        <span aria-hidden="true">/</span>
        <span class="text-slate-700">New group</span>
    </nav>

    <div class="rounded-xl border border-slate-200 bg-white p-6 sm:p-8 space-y-6">
        <div class="space-y-1">
            <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Create a group</h1>
            <p class="text-sm text-slate-500">You'll be the admin. Choose one-time events or recurring monthly cycles.</p>
        </div>

        <form method="POST" action="<?= Html::e(Url::to('/groups')) ?>" data-group-form novalidate class="space-y-4">
            <?= Html::csrfField() ?>

            <div>
                <span class="block text-sm font-medium text-slate-700">Group type <span class="text-rose-600" aria-hidden="true">*</span></span>
                <div class="mt-1.5 grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-slate-200 p-3 hover:bg-slate-50">
                        <input type="radio" name="group_type" value="one_time"
                               <?= $selectedType === 'one_time' ? 'checked' : '' ?>
                               class="mt-0.5 h-4 w-4 text-indigo-600 focus:ring-indigo-500">
                        <span>
                            <span class="block text-sm font-medium text-slate-900">One-Time Group</span>
                            <span class="block text-xs text-slate-500">Tour, picnic, event, or trip</span>
                        </span>
                    </label>
                    <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-slate-200 p-3 hover:bg-slate-50">
                        <input type="radio" name="group_type" value="monthly"
                               <?= $selectedType === 'monthly' ? 'checked' : '' ?>
                               class="mt-0.5 h-4 w-4 text-indigo-600 focus:ring-indigo-500">
                        <span>
                            <span class="block text-sm font-medium text-slate-900">Monthly Group</span>
                            <span class="block text-xs text-slate-500">Hostel, mess, or shared apartment</span>
                        </span>
                    </label>
                </div>
                <?php if (isset($errors['group_type'])): ?>
                    <p class="mt-1 text-xs text-rose-700"><?= Html::e($errors['group_type']) ?></p>
                <?php endif; ?>
            </div>

            <div>
                <label for="start_date" class="block text-sm font-medium text-slate-700">
                    Start date <span class="text-rose-600" aria-hidden="true">*</span>
                </label>
                <input type="date" id="start_date" name="start_date" required
                       value="<?= Html::e($startDateValue) ?>"
                       aria-invalid="<?= isset($errors['start_date']) ? 'true' : 'false' ?>"
                       aria-describedby="start_date_error"
                       class="mt-1.5 block h-10 w-full rounded-lg border px-3 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= isset($errors['start_date']) ? 'border-rose-500' : 'border-slate-300 focus:border-indigo-500' ?>">
                <p id="start_date_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['start_date']) ? '' : 'hidden' ?>">
                    <?= Html::e($errors['start_date'] ?? '') ?>
                </p>
            </div>

            <?php View::partial('partials/group-form', ['errors' => $errors, 'values' => $old]); ?>

            <div>
                <label for="currency_code" class="block text-sm font-medium text-slate-700">Currency</label>
                <select id="currency_code" name="currency_code"
                        aria-describedby="currency_code_help currency_code_error"
                        class="mt-1.5 block w-full h-10 rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <?php foreach ($currencies as $currency): ?>
                        <option value="<?= Html::e($currency) ?>" <?= $currency === $selectedCurrency ? 'selected' : '' ?>>
                            <?= Html::e($currency) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p id="currency_code_help" class="mt-1 text-xs text-slate-500">Set once when the group is created.</p>
                <p id="currency_code_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['currency_code']) ? '' : 'hidden' ?>">
                    <?= Html::e($errors['currency_code'] ?? '') ?>
                </p>
            </div>

            <div class="flex flex-col-reverse gap-3 pt-2 sm:flex-row sm:justify-end">
                <a href="<?= Html::e(Url::to('/groups')) ?>"
                   class="inline-flex h-10 items-center justify-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    Cancel
                </a>
                <button type="submit"
                        class="inline-flex h-10 items-center justify-center rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                    Create group
                </button>
            </div>
        </form>
    </div>
</section>
