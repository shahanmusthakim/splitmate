<?php

use App\Helpers\Html;

/**
 * Shared name/description fields for the create and edit group forms.
 *
 * @var array<string, string> $errors
 * @var array<string, string> $values  Current field values
 */
$inputClass = static function (string $field) use ($errors): string {
    $base = 'mt-1.5 block w-full rounded-lg border px-3 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 ';

    return $base . (isset($errors[$field]) ? 'border-rose-500' : 'border-slate-300 focus:border-indigo-500');
};
$description = $values['description'] ?? '';
?>
<div>
    <label for="name" class="block text-sm font-medium text-slate-700">
        Group name <span class="text-rose-600" aria-hidden="true">*</span>
    </label>
    <input type="text" id="name" name="name" required minlength="2" maxlength="100"
           value="<?= Html::e($values['name'] ?? '') ?>"
           aria-invalid="<?= isset($errors['name']) ? 'true' : 'false' ?>"
           aria-describedby="name_error"
           class="h-10 <?= $inputClass('name') ?>"
           placeholder="e.g. Apartment 4B">
    <p id="name_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['name']) ? '' : 'hidden' ?>">
        <?= Html::e($errors['name'] ?? '') ?>
    </p>
</div>

<div>
    <div class="flex items-center justify-between">
        <label for="description" class="block text-sm font-medium text-slate-700">Description</label>
        <span id="description_count" class="text-xs text-slate-500 tabular-nums" aria-live="polite">
            <?= mb_strlen($description, 'UTF-8') ?>/500
        </span>
    </div>
    <textarea id="description" name="description" rows="3" maxlength="500"
              data-char-count="description_count"
              aria-invalid="<?= isset($errors['description']) ? 'true' : 'false' ?>"
              aria-describedby="description_error"
              class="py-2 <?= $inputClass('description') ?>"
              placeholder="What is this group for? (optional)"><?= Html::e($description) ?></textarea>
    <p id="description_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['description']) ? '' : 'hidden' ?>">
        <?= Html::e($errors['description'] ?? '') ?>
    </p>
</div>

<div>
    <label for="end_date" class="block text-sm font-medium text-slate-700">
        End date <span class="font-normal text-slate-400">(optional)</span>
    </label>
    <input type="date" id="end_date" name="end_date"
           value="<?= Html::e($values['end_date'] ?? '') ?>"
           aria-invalid="<?= isset($errors['end_date']) ? 'true' : 'false' ?>"
           aria-describedby="end_date_error"
           class="h-10 <?= $inputClass('end_date') ?>">
    <p id="end_date_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['end_date']) ? '' : 'hidden' ?>">
        <?= Html::e($errors['end_date'] ?? '') ?>
    </p>
</div>
