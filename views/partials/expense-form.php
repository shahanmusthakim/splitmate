<?php

use App\Core\Url;
use App\Helpers\Html;
use App\Helpers\Money;

/**
 * Shared two-column expense form with live equal-split preview.
 *
 * @var string $action
 * @var string $submitLabel
 * @var bool|null $isEdit
 * @var array<string, mixed> $group
 * @var array<int, array<string, mixed>> $members
 * @var array<int, string> $categories
 * @var array<string, mixed> $values
 * @var array<int, int> $participantIds
 * @var int $poolLimitCents
 * @var array<string, string> $errors
 */
$groupId = (int) $group['id'];
$currency = (string) ($group['currency_code'] ?? 'USD');
$poolLimitCents = (int) ($poolLimitCents ?? 0);
$selectedPaidBy = (string) ($values['paid_by'] ?? '');
$selectedCategory = (string) ($values['category'] ?? 'other');
$expenseDateValue = (string) ($values['expense_date'] ?? date('Y-m-d'));
$categories = $categories ?? ['food', 'electricity', 'gas', 'internet', 'rent', 'transportation', 'maintenance', 'supplies', 'other'];

$inputClass = static function (string $field) use ($errors): string {
    $base = 'mt-1.5 block w-full rounded-lg border text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 ';
    return $base . (isset($errors[$field]) ? 'border-rose-500' : 'border-slate-300 focus:border-indigo-500');
};
?>
<form method="POST"
      action="<?= Html::e($action) ?>"
      data-expense-form
      data-currency="<?= Html::e($currency) ?>"
      data-eligible-url="<?= Html::e(Url::to('/api/groups/' . $groupId . '/eligible-members')) ?>"
      data-is-edit="<?= !empty($isEdit) ? '1' : '0' ?>"
      novalidate
      class="grid gap-6 lg:grid-cols-12">
    <?= Html::csrfField() ?>

    <div class="lg:col-span-7 rounded-xl border border-slate-200 bg-white p-6 sm:p-8 space-y-5">
        <div data-form-alert role="alert" class="hidden rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700"></div>

        <div>
            <label for="description" class="block text-sm font-medium text-slate-700">
                Description <span class="text-rose-600" aria-hidden="true">*</span>
            </label>
            <input type="text"
                   id="description"
                   name="description"
                   required
                   minlength="2"
                   maxlength="255"
                   value="<?= Html::e($values['description'] ?? '') ?>"
                   aria-invalid="<?= isset($errors['description']) ? 'true' : 'false' ?>"
                   aria-describedby="description_error"
                   class="h-10 px-3 <?= $inputClass('description') ?>"
                   placeholder="e.g. Weekly groceries">
            <p id="description_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['description']) ? '' : 'hidden' ?>">
                <?= Html::e($errors['description'] ?? '') ?>
            </p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="amount" class="block text-sm font-medium text-slate-700">
                    Total amount (<?= Html::e($currency) ?>) <span class="text-rose-600" aria-hidden="true">*</span>
                </label>
                <div class="relative mt-1.5">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm font-medium text-slate-500">
                        <?= Html::e($currency) ?>
                    </span>
                    <input type="text"
                           id="amount"
                           name="amount"
                           required
                           inputmode="decimal"
                           autocomplete="off"
                           value="<?= Html::e($values['amount'] ?? '') ?>"
                           aria-invalid="<?= isset($errors['amount']) ? 'true' : 'false' ?>"
                           aria-describedby="amount_error"
                           class="block h-10 w-full rounded-lg border pl-12 pr-3 text-right text-sm font-medium tabular-nums text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= isset($errors['amount']) ? 'border-rose-500' : 'border-slate-300 focus:border-indigo-500' ?>"
                           placeholder="0.00">
                </div>
                <p id="amount_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['amount']) ? '' : 'hidden' ?>">
                    <?= Html::e($errors['amount'] ?? '') ?>
                </p>
            </div>

            <div>
                <label for="expense_date" class="block text-sm font-medium text-slate-700">
                    Date <span class="text-rose-600" aria-hidden="true">*</span>
                </label>
                <input type="date"
                       id="expense_date"
                       name="expense_date"
                       required
                       value="<?= Html::e($values['expense_date'] ?? date('Y-m-d')) ?>"
                       aria-invalid="<?= isset($errors['expense_date']) ? 'true' : 'false' ?>"
                       aria-describedby="expense_date_error"
                       class="h-10 px-3 <?= $inputClass('expense_date') ?>">
                <p id="expense_date_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['expense_date']) ? '' : 'hidden' ?>">
                    <?= Html::e($errors['expense_date'] ?? '') ?>
                </p>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="category" class="block text-sm font-medium text-slate-700">
                    Category <span class="text-rose-600" aria-hidden="true">*</span>
                </label>
                <select id="category"
                        name="category"
                        aria-invalid="<?= isset($errors['category']) ? 'true' : 'false' ?>"
                        aria-describedby="category_error"
                        class="h-10 bg-white px-3 <?= $inputClass('category') ?>">
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= Html::e($cat) ?>" <?= $selectedCategory === $cat ? 'selected' : '' ?>>
                            <?= Html::e(ucfirst($cat)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p id="category_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['category']) ? '' : 'hidden' ?>">
                    <?= Html::e($errors['category'] ?? '') ?>
                </p>
            </div>

            <div>
                <label for="paid_by" class="block text-sm font-medium text-slate-700">
                    Paid from / Paid by <span class="text-xs font-normal text-slate-500">(optional payer)</span>
                </label>
                <select id="paid_by"
                        name="paid_by"
                        data-pool-limit-cents="<?= $poolLimitCents ?>"
                        aria-invalid="<?= isset($errors['paid_by']) ? 'true' : 'false' ?>"
                        aria-describedby="paid_by_help paid_by_error"
                        class="h-10 bg-white px-3 <?= $inputClass('paid_by') ?>">
                    <option value="" <?= $selectedPaidBy === '' ? 'selected' : '' ?>>
                        Group Balance (Available: <?= Html::e(Money::format($poolLimitCents, $currency)) ?>)
                    </option>
                    <optgroup label="Optional: Paid individually by a member">
                        <?php foreach ($members as $member): ?>
                            <?php $mid = (string) (int) $member['user_id']; ?>
                            <option value="<?= $mid ?>" <?= $selectedPaidBy === $mid ? 'selected' : '' ?>>
                                <?= Html::e($member['full_name']) ?> (paid out of pocket)
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                </select>
                <p id="paid_by_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['paid_by']) ? '' : 'hidden' ?>">
                    <?= Html::e($errors['paid_by'] ?? '') ?>
                </p>
            </div>
        </div>
        <p id="paid_by_help" class="text-xs text-slate-500">
            Default uses the shared Group Balance funded by member deposits. Select a member only if paid out of pocket.
        </p>

        <fieldset class="space-y-2.5" aria-describedby="participants_error">
            <div class="flex items-center justify-between">
                <legend class="text-sm font-medium text-slate-700">
                    Split equally between <span class="text-rose-600" aria-hidden="true">*</span>
                </legend>
                <div class="flex gap-3 text-xs">
                    <button type="button" data-select-all class="font-medium text-indigo-600 hover:underline">Select all eligible</button>
                    <button type="button" data-select-none class="font-medium text-slate-500 hover:underline">Clear</button>
                </div>
            </div>

            <div data-late-joiner-notice class="hidden rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800"></div>

            <div class="divide-y divide-slate-200 rounded-lg border <?= isset($errors['participants']) ? 'border-rose-500' : 'border-slate-200' ?>">
                <?php foreach ($members as $member): ?>
                    <?php
                    $mid = (int) $member['user_id'];
                    $effFrom = (string) ($member['effective_from'] ?? '');
                    $eligibleOnDate = ($effFrom === '' || $effFrom <= $expenseDateValue);
                    $checked = $eligibleOnDate && in_array($mid, $participantIds, true);
                    ?>
                    <label data-member-row
                           data-user-id="<?= $mid ?>"
                           data-effective-from="<?= Html::e($effFrom) ?>"
                           class="flex cursor-pointer items-center justify-between gap-3 px-3.5 py-2.5 hover:bg-slate-50 <?= $eligibleOnDate ? '' : 'opacity-60' ?>">
                        <span class="flex items-center gap-3 min-w-0">
                            <input type="checkbox"
                                   name="participants[]"
                                   value="<?= $mid ?>"
                                   data-participant-name="<?= Html::e($member['full_name']) ?>"
                                   <?= $checked ? 'checked' : '' ?>
                                   <?= $eligibleOnDate ? '' : 'disabled' ?>
                                   class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 disabled:cursor-not-allowed">
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-medium text-slate-900"><?= Html::e($member['full_name']) ?></span>
                                <?php if ($effFrom !== ''): ?>
                                    <span class="block text-[11px] text-slate-400">Effective <?= Html::e($effFrom) ?></span>
                                <?php endif; ?>
                            </span>
                        </span>
                        <span class="flex items-center gap-2 shrink-0">
                            <span data-late-joiner-badge class="<?= $eligibleOnDate ? 'hidden' : '' ?> rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-medium text-amber-800">
                                Joined after date
                            </span>
                            <span class="text-xs text-slate-500"><?= Html::e($member['email']) ?></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>

            <p id="participants_error" class="text-xs text-rose-700 <?= isset($errors['participants']) ? '' : 'hidden' ?>">
                <?= Html::e($errors['participants'] ?? '') ?>
            </p>
        </fieldset>

        <div class="flex flex-col-reverse gap-3 pt-2 sm:flex-row sm:justify-end">
            <a href="<?= Html::e(Url::to('/groups/' . $groupId)) ?>"
               class="inline-flex h-10 items-center justify-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-700 hover:bg-slate-50">
                Cancel
            </a>
            <button type="submit"
                    data-submit-btn
                    class="inline-flex h-10 items-center justify-center gap-2 rounded-lg bg-indigo-600 px-5 text-sm font-medium text-white hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60">
                <span data-spinner class="hidden h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent" aria-hidden="true"></span>
                <span data-submit-label><?= Html::e($submitLabel) ?></span>
            </button>
        </div>
    </div>

    <!-- Live Equal Split Preview -->
    <aside class="lg:col-span-5">
        <div class="rounded-xl border border-slate-200 bg-white p-6 space-y-4 lg:sticky lg:top-6">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Split preview</h2>
                    <p class="text-xs text-slate-500">Equal split with cent-exact rounding</p>
                </div>
                <span data-preview-count class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-medium text-indigo-700">
                    <?= count($participantIds) ?> selected
                </span>
            </div>

            <ul data-preview-list class="divide-y divide-slate-200 text-sm">
                <li class="py-3 text-slate-500">Enter an amount and pick participants to preview each share.</li>
            </ul>

            <div class="flex items-center justify-between border-t border-slate-200 pt-3 text-sm font-semibold text-slate-900">
                <span>Total</span>
                <span data-preview-total class="tabular-nums">--</span>
            </div>
            <p class="text-xs text-slate-500">
                If an amount does not divide evenly, extra cents (+0.01) are distributed deterministically to the first selected participants so shares always sum to the exact total.
            </p>
        </div>
    </aside>
</form>
