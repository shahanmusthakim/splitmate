<?php

use App\Core\Auth;
use App\Core\Config;
use App\Core\Url;
use App\Helpers\Html;

/** @var string $content */
$pageTitle = $title ?? Config::get('app.name', 'SplitMate');
$authUser = Auth::user();
$notifUnreadCount = $authUser !== null ? (new \App\Models\Notification())->unreadCountForUser((int) $authUser['id']) : 0;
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
<body class="min-h-screen bg-[#F8FAFC] font-sans text-slate-700 antialiased flex flex-col">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-indigo-600 focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-white">
        Skip to main content
    </a>

    <?php $currentPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'; ?>
    <header class="sticky top-0 z-40 border-b border-slate-200/80 bg-white/95 backdrop-blur-sm">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6 lg:px-8">
            <a href="<?= Html::e(Url::to('/')) ?>" class="flex items-center gap-2.5 text-slate-900 font-semibold text-base tracking-tight">
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-600 text-white text-sm font-bold shadow-sm">S</span>
                <span><?= Html::e(Config::get('app.name', 'SplitMate')) ?></span>
            </a>

            <nav aria-label="Primary" class="flex flex-wrap items-center gap-1 sm:gap-2">
                <?php if ($authUser !== null): ?>
                    <a href="<?= Html::e(Url::to('/dashboard')) ?>"
                       class="inline-flex h-9 items-center rounded-lg px-2.5 sm:px-3 text-sm font-medium transition-colors <?= str_contains($currentPath, '/dashboard') ? 'bg-indigo-50 text-indigo-700' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' ?>">
                        Dashboard
                    </a>
                    <a href="<?= Html::e(Url::to('/groups')) ?>"
                       class="inline-flex h-9 items-center rounded-lg px-2.5 sm:px-3 text-sm font-medium transition-colors <?= str_contains($currentPath, '/groups') ? 'bg-indigo-50 text-indigo-700' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' ?>">
                        Groups
                    </a>

                    <!-- Notification Bell Dropdown -->
                    <div class="relative"
                         data-notif-root
                         data-list-url="<?= Html::e(Url::to('/api/notifications')) ?>"
                         data-read-all-url="<?= Html::e(Url::to('/api/notifications/read-all')) ?>"
                         data-inbox-url="<?= Html::e(Url::to('/notifications')) ?>"
                         data-unread-count="<?= $notifUnreadCount ?>">
                        <button type="button"
                                data-notif-toggle
                                aria-label="Notifications"
                                aria-expanded="false"
                                aria-controls="notification-popover"
                                class="relative inline-flex h-9 w-9 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
                            </svg>
                            <span data-notif-badge
                                  class="<?= $notifUnreadCount > 0 ? 'inline-flex' : 'hidden' ?> absolute -top-0.5 -right-0.5 min-w-[1.1rem] h-[1.1rem] items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-semibold leading-none text-white">
                                <?= $notifUnreadCount > 99 ? '99+' : $notifUnreadCount ?>
                            </span>
                        </button>

                        <div id="notification-popover"
                             data-notif-popover
                             hidden
                             role="region"
                             aria-label="Recent notifications"
                             class="fixed left-4 right-4 top-[4.25rem] sm:absolute sm:left-auto sm:right-0 sm:top-full sm:mt-2 sm:w-96 z-50 rounded-xl border border-slate-200 bg-white shadow-lg overflow-hidden">
                            <div class="flex items-center justify-between border-b border-slate-200 px-4 py-2.5">
                                <span class="text-sm font-semibold text-slate-900">Notifications</span>
                                <div class="flex items-center gap-3">
                                    <button type="button"
                                            data-notif-mark-all
                                            class="text-xs font-medium text-indigo-600 hover:text-indigo-700 disabled:opacity-50">
                                        Mark all read
                                    </button>
                                    <a href="<?= Html::e(Url::to('/notifications')) ?>"
                                       class="text-xs font-medium text-slate-600 hover:text-slate-900">
                                        View all
                                    </a>
                                </div>
                            </div>

                            <div data-notif-status hidden class="px-4 py-2 text-xs"></div>

                            <div data-notif-loading hidden class="p-4 space-y-3" aria-busy="true">
                                <div class="h-3 w-1/2 rounded bg-slate-200 animate-pulse motion-reduce:animate-none"></div>
                                <div class="h-3 w-5/6 rounded bg-slate-100 animate-pulse motion-reduce:animate-none"></div>
                                <div class="h-3 w-2/3 rounded bg-slate-100 animate-pulse motion-reduce:animate-none"></div>
                            </div>

                            <div data-notif-error hidden class="p-4 text-center space-y-2">
                                <p class="text-xs text-rose-700" data-notif-error-text>Could not load notifications.</p>
                                <button type="button"
                                        data-notif-retry
                                        class="inline-flex h-7 items-center rounded-md border border-slate-300 bg-white px-2.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                    Retry
                                </button>
                            </div>

                            <div data-notif-empty hidden class="px-4 py-8 text-center">
                                <p class="text-sm font-medium text-slate-700">You&rsquo;re all caught up</p>
                                <p class="mt-0.5 text-xs text-slate-500">New deposit and expense updates appear here.</p>
                            </div>

                            <div data-notif-list class="max-h-80 overflow-y-auto divide-y divide-slate-100"></div>
                        </div>
                    </div>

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
    <?php if ($authUser !== null): ?>
        <script src="<?= Html::e(Url::asset('js/notifications.js')) ?>"></script>
    <?php endif; ?>
    <?php foreach (($externalScripts ?? []) as $extUrl): ?>
        <script src="<?= Html::e($extUrl) ?>"></script>
    <?php endforeach; ?>
    <?php foreach (($scripts ?? []) as $script): ?>
        <script src="<?= Html::e(Url::asset($script)) ?>"></script>
    <?php endforeach; ?>
</body>
</html>
