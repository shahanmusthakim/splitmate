<?php

use App\Core\Session;
use App\Helpers\Html;

$flashes = Session::pullFlashes();
if ($flashes === []) {
    return;
}

$styles = [
    'success' => 'border-emerald-200 bg-emerald-50 text-emerald-700',
    'error'   => 'border-rose-200 bg-rose-50 text-rose-700',
    'warning' => 'border-amber-200 bg-amber-50 text-amber-700',
    'info'    => 'border-sky-200 bg-sky-50 text-sky-700',
];
?>
<div class="mx-auto max-w-6xl px-4 pt-6 sm:px-6 lg:px-8 space-y-3" aria-live="polite">
    <?php foreach ($flashes as $type => $message): ?>
        <?php $class = $styles[$type] ?? $styles['info']; ?>
        <div role="status" class="rounded-lg border px-4 py-3 text-sm font-medium <?= Html::e($class) ?>">
            <?= Html::e($message) ?>
        </div>
    <?php endforeach; ?>
</div>
