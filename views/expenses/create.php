<?php

use App\Core\Url;
use App\Core\View;
use App\Helpers\Html;

/** @var array<string, mixed> $group */
/** @var array<int, array<string, mixed>> $members */
/** @var int $currentUserId */
/** @var int $poolLimitCents */
/** @var array<int, string> $categories */
/** @var array<string, string> $errors */
/** @var array<string, mixed> $old */
/** @var array<int, int> $participantIds */

$groupId = (int) $group['id'];
$values = [
    'description'  => (string) ($old['description'] ?? ''),
    'amount'       => (string) ($old['amount'] ?? ''),
    'expense_date' => (string) ($old['expense_date'] ?? date('Y-m-d')),
    'category'     => (string) ($old['category'] ?? 'other'),
    'paid_by'      => (string) ($old['paid_by'] ?? ''),
];
?>
<section class="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8 space-y-5">
    <nav aria-label="Breadcrumb" class="text-sm text-slate-500">
        <a href="<?= Html::e(Url::to('/groups')) ?>" class="hover:text-slate-700 hover:underline">Groups</a>
        <span aria-hidden="true">/</span>
        <a href="<?= Html::e(Url::to('/groups/' . $groupId)) ?>" class="hover:text-slate-700 hover:underline"><?= Html::e($group['name']) ?></a>
        <span aria-hidden="true">/</span>
        <span class="text-slate-700">Add expense</span>
    </nav>

    <div>
        <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Add expense</h1>
        <p class="text-sm text-slate-500">Record a shared cost for <?= Html::e($group['name']) ?>.</p>
    </div>

    <?php View::partial('partials/expense-form', [
        'action'         => Url::to('/groups/' . $groupId . '/expenses'),
        'submitLabel'    => 'Save expense',
        'isEdit'         => false,
        'group'          => $group,
        'members'        => $members,
        'categories'     => $categories ?? ['food', 'electricity', 'gas', 'internet', 'rent', 'transportation', 'maintenance', 'supplies', 'other'],
        'values'         => $values,
        'participantIds' => $participantIds,
        'poolLimitCents' => $poolLimitCents ?? 0,
        'errors'         => $errors,
    ]); ?>
</section>
