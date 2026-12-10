<?php

use App\Core\Url;
use App\Helpers\Html;

/** @var array<int, array<string, mixed>> $groups */
?>
<section class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8 space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Groups</h1>
            <p class="text-sm text-slate-500">Groups you belong to. Only members can see a group.</p>
        </div>
        <a href="<?= Html::e(Url::to('/groups/create')) ?>"
           class="inline-flex h-10 w-fit items-center justify-center rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
            New group
        </a>
    </div>

    <?php if ($groups === []): ?>
        <div class="rounded-xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center space-y-3">
            <svg class="mx-auto h-10 w-10 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z" />
            </svg>
            <h2 class="text-base font-medium text-slate-900">You're not in any groups yet</h2>
            <p class="text-sm text-slate-500">Create a group, then add your roommates or teammates.</p>
            <a href="<?= Html::e(Url::to('/groups/create')) ?>"
               class="inline-flex h-10 items-center justify-center rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700">
                Create your first group
            </a>
        </div>
    <?php else: ?>
        <ul class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <?php foreach ($groups as $group): ?>
                <li>
                    <a href="<?= Html::e(Url::to('/groups/' . (int) $group['id'])) ?>"
                       class="flex h-full flex-col rounded-xl border border-slate-200 bg-white p-5 hover:border-indigo-300 hover:bg-indigo-50/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                        <div class="flex items-start justify-between gap-3">
                            <h2 class="text-base font-semibold text-slate-900 break-words"><?= Html::e($group['name']) ?></h2>
                            <div class="flex shrink-0 flex-wrap justify-end gap-1">
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700">
                                    <?= ($group['group_type'] ?? 'one_time') === 'monthly' ? 'Monthly' : 'One-Time' ?>
                                </span>
                                <?php if (($group['status'] ?? 'active') === 'closed'): ?>
                                    <span class="rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-800">Closed</span>
                                <?php endif; ?>
                                <?php if ($group['role'] === 'admin'): ?>
                                    <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-medium text-indigo-700">Admin</span>
                                <?php else: ?>
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700">Member</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <p class="mt-2 flex-1 text-sm text-slate-500 line-clamp-2">
                            <?= Html::e($group['description'] ?? '') !== '' ? Html::e($group['description']) : 'No description' ?>
                        </p>
                        <p class="mt-4 text-xs text-slate-500">
                            <?= (int) $group['member_count'] ?> <?= (int) $group['member_count'] === 1 ? 'member' : 'members' ?>
                            &middot; <?= Html::e($group['currency_code']) ?>
                            &middot; Started <?= Html::e((string) ($group['start_date'] ?? Html::date($group['created_at']))) ?>
                        </p>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
