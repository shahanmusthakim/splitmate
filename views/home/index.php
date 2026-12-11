<?php

use App\Core\Auth;
use App\Core\Url;
use App\Helpers\Html;

/** @var string $appName */
$isLoggedIn = Auth::check();
?>
<section class="mx-auto max-w-6xl px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
    <div class="grid gap-10 lg:grid-cols-12 lg:items-center">
        <div class="lg:col-span-7 space-y-6">
            <span class="inline-flex items-center rounded-full bg-indigo-50 px-3 py-1 text-xs font-medium text-indigo-700">
                Shared Expense &amp; Debt Tracker
            </span>

            <h1 class="text-4xl font-semibold tracking-tight text-slate-900 sm:text-5xl">
                Split shared expenses without the awkward math.
            </h1>

            <p class="max-w-xl text-base text-slate-600 leading-relaxed">
                <?= Html::e($appName) ?> helps hostels, roommates, students, and small teams track member deposits,
                split shared expenses equally down to the cent, and inspect group balances clearly.
            </p>

            <div class="flex flex-wrap items-center gap-3">
                <?php if ($isLoggedIn): ?>
                    <a href="<?= Html::e(Url::to('/dashboard')) ?>"
                       class="inline-flex h-11 items-center justify-center rounded-lg bg-indigo-600 px-5 text-sm font-medium text-white hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                        Go to Dashboard
                    </a>
                    <a href="<?= Html::e(Url::to('/groups')) ?>"
                       class="inline-flex h-11 items-center justify-center rounded-lg border border-slate-300 bg-white px-5 text-sm font-medium text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                        View Groups
                    </a>
                <?php else: ?>
                    <a href="<?= Html::e(Url::to('/signup')) ?>"
                       class="inline-flex h-11 items-center justify-center rounded-lg bg-indigo-600 px-5 text-sm font-medium text-white hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                        Create free account
                    </a>
                    <a href="<?= Html::e(Url::to('/login')) ?>"
                       class="inline-flex h-11 items-center justify-center rounded-lg border border-slate-300 bg-white px-5 text-sm font-medium text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                        Log in
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div class="lg:col-span-5">
            <div class="rounded-xl border border-slate-200 bg-white p-6 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Sample Group</p>
                        <h2 class="text-base font-semibold text-slate-900">Apartment 4B</h2>
                    </div>
                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">3 members</span>
                </div>

                <ul class="divide-y divide-slate-200 text-sm">
                    <li class="flex items-center justify-between py-2.5">
                        <span class="text-slate-700">Alice Johnson</span>
                        <span class="font-medium tabular-nums text-rose-700">you owe $6.03</span>
                    </li>
                    <li class="flex items-center justify-between py-2.5">
                        <span class="text-slate-700">Charlie Davis</span>
                        <span class="font-medium tabular-nums text-emerald-700">owes you $20.88</span>
                    </li>
                </ul>

                <p class="text-xs text-slate-500">
                    Static preview from approved UI plan &middot; Bob Smith perspective.
                </p>
            </div>
        </div>
    </div>
</section>
