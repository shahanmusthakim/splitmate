<?php

use App\Core\Url;
use App\Helpers\Html;

/** @var array<int, array<string, mixed>> $items */
/** @var int $unreadCount */
/** @var bool $unreadOnly */
?>
<section class="mx-auto max-w-4xl px-4 py-8 sm:px-6 lg:px-8 space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Notifications</h1>
            <p class="text-sm text-slate-500">
                Updates on deposits, shared expenses, individual charges, and monthly reports.
                <?php if ($unreadCount > 0): ?>
                    <span class="ml-1 inline-flex items-center rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700">
                        <?= $unreadCount ?> unread
                    </span>
                <?php endif; ?>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <div class="inline-flex rounded-lg border border-slate-200 bg-white p-0.5" role="group" aria-label="Notification filter">
                <a href="<?= Html::e(Url::to('/notifications')) ?>"
                   class="rounded-md px-3 py-1.5 text-xs font-medium <?= !$unreadOnly ? 'bg-indigo-50 text-indigo-700' : 'text-slate-600 hover:text-slate-900' ?>">
                    All
                </a>
                <a href="<?= Html::e(Url::to('/notifications?filter=unread')) ?>"
                   class="rounded-md px-3 py-1.5 text-xs font-medium <?= $unreadOnly ? 'bg-indigo-50 text-indigo-700' : 'text-slate-600 hover:text-slate-900' ?>">
                    Unread (<?= $unreadCount ?>)
                </a>
            </div>

            <?php if ($unreadCount > 0): ?>
                <form method="POST" action="<?= Html::e(Url::to('/notifications/read-all')) ?>" class="inline">
                    <?= Html::csrfField() ?>
                    <button type="submit"
                            class="inline-flex h-9 items-center rounded-lg border border-slate-300 bg-white px-3 text-xs font-medium text-slate-700 hover:bg-slate-50">
                        Mark all read
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($items === []): ?>
        <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
            <p class="text-sm font-medium text-slate-700">
                <?= $unreadOnly ? 'You have no unread notifications.' : 'No notifications yet.' ?>
            </p>
            <p class="mt-1 text-xs text-slate-500">
                Financial updates from your groups will appear here automatically.
            </p>
        </div>
    <?php else: ?>
        <div class="divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white overflow-hidden">
            <?php foreach ($items as $item): ?>
                <?php
                $isRead = (int) ($item['is_read'] ?? 0) === 1;
                $type = (string) ($item['notification_type'] ?? '');
                $badgeStyle = 'bg-slate-100 text-slate-700';
                $badgeText = 'Update';
                if (str_contains($type, 'deposit')) {
                    $badgeStyle = 'bg-emerald-50 text-emerald-700';
                    $badgeText = 'Deposit';
                } elseif (str_contains($type, 'individual')) {
                    $badgeStyle = 'bg-rose-50 text-rose-700';
                    $badgeText = 'Individual';
                } elseif (str_contains($type, 'expense')) {
                    $badgeStyle = 'bg-amber-50 text-amber-800';
                    $badgeText = 'Expense';
                } elseif (str_contains($type, 'report')) {
                    $badgeStyle = 'bg-indigo-50 text-indigo-700';
                    $badgeText = 'Report';
                }
                ?>
                <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-start sm:justify-between <?= $isRead ? 'bg-white' : 'bg-indigo-50/40' ?>">
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <?php if (!$isRead): ?>
                                <span class="inline-block h-2 w-2 rounded-full bg-indigo-600" title="Unread"></span>
                            <?php endif; ?>
                            <span class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-medium <?= $badgeStyle ?>">
                                <?= Html::e($badgeText) ?>
                            </span>
                            <a href="<?= Html::e(Url::to('/groups/' . (int) $item['group_id'])) ?>"
                               class="text-xs font-medium text-indigo-600 hover:underline">
                                <?= Html::e((string) $item['group_name']) ?>
                            </a>
                            <span class="text-xs text-slate-400">
                                <?= Html::e(!empty($item['created_at']) ? date('M j, Y g:i A', strtotime((string) $item['created_at'])) : '') ?>
                            </span>
                        </div>
                        <p class="text-sm font-medium text-slate-900"><?= Html::e((string) $item['title']) ?></p>
                        <p class="text-sm text-slate-600"><?= Html::e((string) $item['message']) ?></p>
                    </div>

                    <div class="flex shrink-0 items-center gap-2">
                        <a href="<?= Html::e(Url::to('/groups/' . (int) $item['group_id'])) ?>"
                           class="inline-flex h-8 items-center rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
                            Open group
                        </a>
                        <?php if (!$isRead): ?>
                            <form method="POST" action="<?= Html::e(Url::to('/notifications/' . (int) $item['id'] . '/read' . ($unreadOnly ? '?filter=unread' : ''))) ?>">
                                <?= Html::csrfField() ?>
                                <button type="submit"
                                        class="inline-flex h-8 items-center rounded-lg bg-indigo-600 px-2.5 text-xs font-medium text-white hover:bg-indigo-700">
                                    Mark read
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
