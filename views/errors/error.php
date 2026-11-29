<?php

use App\Core\Url;
use App\Helpers\Html;

/** @var int $status */
/** @var string $message */
/** @var string|null $debugDetails */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Error <?= Html::e((string) $status) ?> &mdash; SplitMate</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-700 antialiased flex items-center justify-center p-4">
    <main class="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 sm:p-8 text-center space-y-4">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">
            Error <?= Html::e((string) $status) ?>
        </p>
        <h1 class="text-2xl font-semibold tracking-tight text-slate-900">
            <?= $status === 404 ? 'Page not found' : 'Something went wrong' ?>
        </h1>
        <p class="text-sm text-slate-600">
            <?= Html::e($message) ?>
        </p>

        <?php if ($debugDetails !== null): ?>
            <pre class="mt-4 overflow-x-auto rounded-lg border border-rose-200 bg-rose-50 p-3 text-left text-xs text-rose-700"><?= Html::e($debugDetails) ?></pre>
        <?php endif; ?>

        <div class="pt-2">
            <a href="<?= Html::e(Url::to('/')) ?>"
               class="inline-flex h-10 items-center justify-center rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700">
                Back to home
            </a>
        </div>
    </main>
</body>
</html>
