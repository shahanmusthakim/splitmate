<?php

use App\Core\Auth;
use App\Core\Config;
use App\Core\Url;
use App\Helpers\Html;

/** @var string $content */
$pageTitle = $title ?? Config::get('app.name', 'SplitMate');
$authUser = Auth::user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= Html::csrfMeta() ?>
    <title><?= Html::e($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                    },
                },
            },
        };
    </script>
    <link rel="stylesheet" href="<?= Html::e(Url::asset('css/app.css')) ?>">
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-700 antialiased flex flex-col">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-indigo-600 focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-white">
        Skip to main content
    </a>

    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6 lg:px-8">
            <a href="<?= Html::e(Url::to('/')) ?>" class="flex items-center gap-2.5 text-slate-900 font-semibold text-lg tracking-tight">
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-600 text-white text-sm font-bold">S</span>
                <span><?= Html::e(Config::get('app.name', 'SplitMate')) ?></span>
            </a>

            <nav aria-label="Primary" class="flex flex-wrap items-center gap-1.5 sm:gap-3">
                <?php if ($authUser !== null): ?>
                    <a href="<?= Html::e(Url::to('/dashboard')) ?>"
                       class="inline-flex h-9 items-center rounded-lg px-2.5 sm:px-3 text-sm font-medium text-slate-700 hover:bg-slate-100">
                        Dashboard
                    </a>
                    <a href="<?= Html::e(Url::to('/groups')) ?>"
                       class="inline-flex h-9 items-center rounded-lg px-2.5 sm:px-3 text-sm font-medium text-slate-700 hover:bg-slate-100">
                        Groups
                    </a>
                    <a href="<?= Html::e(Url::to('/settlements')) ?>"
                       class="inline-flex h-9 items-center rounded-lg px-2.5 sm:px-3 text-sm font-medium text-slate-700 hover:bg-slate-100">
                        Settlements
                    </a>
                    <a href="<?= Html::e(Url::to('/profile')) ?>"
                       class="inline-flex h-9 items-center rounded-lg px-2.5 sm:px-3 text-sm font-medium text-slate-700 hover:bg-slate-100">
                        <?= Html::e($authUser['full_name']) ?>
                    </a>
                    <form method="POST" action="<?= Html::e(Url::to('/logout')) ?>" class="inline">
                        <?= Html::csrfField() ?>
                        <button type="submit"
                                class="inline-flex h-9 items-center rounded-lg border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                            Log out
                        </button>
                    </form>
                <?php else: ?>
                    <a href="<?= Html::e(Url::to('/login')) ?>"
                       class="inline-flex h-9 items-center rounded-lg px-3 text-sm font-medium text-slate-700 hover:bg-slate-100">
                        Log in
                    </a>
                    <a href="<?= Html::e(Url::to('/signup')) ?>"
                       class="inline-flex h-9 items-center rounded-lg bg-indigo-600 px-3.5 text-sm font-medium text-white hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                        Sign up
                    </a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main id="main-content" class="flex-1">
        <?php \App\Core\View::partial('partials/flash'); ?>
        <?= $content ?>
    </main>

    <footer class="border-t border-slate-200 bg-white py-6">
        <div class="mx-auto flex max-w-6xl flex-col gap-2 px-4 text-xs text-slate-500 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
            <p><?= Html::e(Config::get('app.name', 'SplitMate')) ?> &mdash; Shared Expense &amp; Debt Tracker</p>
            <p>University Final Project &middot; PHP 8+ OOP &amp; MySQL</p>
        </div>
    </footer>

    <script src="<?= Html::e(Url::asset('js/app.js')) ?>"></script>
    <script src="<?= Html::e(Url::asset('js/auth.js')) ?>"></script>
    <?php foreach (($externalScripts ?? []) as $extUrl): ?>
        <script src="<?= Html::e($extUrl) ?>"></script>
    <?php endforeach; ?>
    <?php foreach (($scripts ?? []) as $script): ?>
        <script src="<?= Html::e(Url::asset($script)) ?>"></script>
    <?php endforeach; ?>
</body>
</html>
