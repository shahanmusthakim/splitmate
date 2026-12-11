<?php

use App\Core\Url;
use App\Helpers\Html;

/** @var array<string, mixed> $user */
/** @var bool $hasPassword */
/** @var array<string, mixed>|null $googleAccount */
/** @var bool $googleEnabled */
/** @var array<string, string> $errors */
/** @var array<string, string> $old */
$hasPassword = $hasPassword ?? true;
$googleAccount = $googleAccount ?? null;
$googleEnabled = $googleEnabled ?? false;

$nameParts = preg_split('/\s+/', trim((string) ($user['full_name'] ?? 'U'))) ?: ['U'];
$initials = '';
foreach (array_slice($nameParts, 0, 2) as $part) {
    $initials .= strtoupper(mb_substr($part, 0, 1, 'UTF-8'));
}
$memberSince = !empty($user['created_at']) ? date('M j, Y', strtotime((string) $user['created_at'])) : 'Recently';
?>
<section class="mx-auto max-w-4xl px-4 py-8 sm:px-6 lg:px-8 space-y-6">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Your Profile</h1>
            <p class="text-sm text-slate-500">Manage your account details and password.</p>
        </div>
        <span class="inline-flex w-fit items-center rounded-full bg-indigo-50 px-3 py-1 text-xs font-medium text-indigo-700">
            Member since <?= Html::e($memberSince) ?>
        </span>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <!-- Edit Profile Card -->
        <div class="rounded-xl border border-slate-200 bg-white p-6 space-y-5">
            <div class="flex items-center gap-3.5 border-b border-slate-200 pb-4">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-sm font-semibold text-white">
                    <?= Html::e($initials) ?>
                </div>
                <div class="min-w-0">
                    <h2 class="truncate text-lg font-semibold text-slate-900"><?= Html::e($user['full_name']) ?></h2>
                    <p class="truncate text-sm text-slate-500"><?= Html::e($user['email']) ?></p>
                </div>
            </div>

            <form method="POST" action="<?= Html::e(Url::to('/profile')) ?>" data-validate-form="profile" novalidate class="space-y-4">
                <?= Html::csrfField() ?>

                <div>
                    <label for="profile_full_name" class="block text-sm font-medium text-slate-700">
                        Full name <span class="text-rose-600" aria-hidden="true">*</span>
                    </label>
                    <input type="text"
                           id="profile_full_name"
                           name="full_name"
                           required
                           minlength="2"
                           maxlength="100"
                           value="<?= Html::e($old['full_name'] ?? (string) $user['full_name']) ?>"
                           aria-invalid="<?= isset($errors['full_name']) ? 'true' : 'false' ?>"
                           aria-describedby="profile_full_name_error"
                           class="mt-1.5 block w-full h-10 rounded-lg border px-3 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= isset($errors['full_name']) ? 'border-rose-500' : 'border-slate-300 focus:border-indigo-500' ?>">
                    <p id="profile_full_name_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['full_name']) ? '' : 'hidden' ?>">
                        <?= Html::e($errors['full_name'] ?? '') ?>
                    </p>
                </div>

                <div>
                    <label for="profile_email" class="block text-sm font-medium text-slate-700">Email address</label>
                    <input type="email"
                           id="profile_email"
                           value="<?= Html::e($user['email']) ?>"
                           disabled
                           class="mt-1.5 block w-full h-10 rounded-lg border border-slate-200 bg-slate-50 px-3 text-sm text-slate-500 cursor-not-allowed">
                    <p class="mt-1 text-xs text-slate-500">Email address cannot be changed.</p>
                </div>

                <button type="submit"
                        class="inline-flex h-10 items-center justify-center rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                    Save changes
                </button>
            </form>
        </div>

        <!-- Change / Set Password Card -->
        <div class="rounded-xl border border-slate-200 bg-white p-6 space-y-5">
            <div class="border-b border-slate-200 pb-4">
                <h2 class="text-lg font-semibold text-slate-900"><?= $hasPassword ? 'Change password' : 'Set a password' ?></h2>
                <p class="text-sm text-slate-500">
                    <?= $hasPassword
                        ? 'Enter your current password to set a new one.'
                        : 'Add a local password so you can also log in with email and password or unlink Google safely.' ?>
                </p>
            </div>

            <form method="POST" action="<?= Html::e(Url::to('/profile/password')) ?>" data-validate-form="password" novalidate class="space-y-4">
                <?= Html::csrfField() ?>

                <?php if ($hasPassword): ?>
                <div>
                    <label for="current_password" class="block text-sm font-medium text-slate-700">
                        Current password <span class="text-rose-600" aria-hidden="true">*</span>
                    </label>
                    <div class="relative mt-1.5">
                        <input type="password"
                               id="current_password"
                               name="current_password"
                               required
                               autocomplete="current-password"
                               aria-invalid="<?= isset($errors['current_password']) ? 'true' : 'false' ?>"
                               aria-describedby="current_password_error"
                               class="block w-full h-10 rounded-lg border pr-16 pl-3 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= isset($errors['current_password']) ? 'border-rose-500' : 'border-slate-300 focus:border-indigo-500' ?>">
                        <button type="button"
                                data-toggle-password="current_password"
                                aria-pressed="false"
                                class="absolute inset-y-0 right-0 px-3 text-xs font-medium text-slate-500 hover:text-slate-700">
                            Show
                        </button>
                    </div>
                    <p id="current_password_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['current_password']) ? '' : 'hidden' ?>">
                        <?= Html::e($errors['current_password'] ?? '') ?>
                    </p>
                </div>
                <?php endif; ?>

                <div>
                    <label for="new_password" class="block text-sm font-medium text-slate-700">
                        New password <span class="text-rose-600" aria-hidden="true">*</span>
                    </label>
                    <div class="relative mt-1.5">
                        <input type="password"
                               id="new_password"
                               name="new_password"
                               required
                               minlength="8"
                               autocomplete="new-password"
                               data-strength-target="change-pw-rules"
                               aria-invalid="<?= isset($errors['new_password']) ? 'true' : 'false' ?>"
                               aria-describedby="new_password_error change-pw-rules"
                               class="block w-full h-10 rounded-lg border pr-16 pl-3 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= isset($errors['new_password']) ? 'border-rose-500' : 'border-slate-300 focus:border-indigo-500' ?>">
                        <button type="button"
                                data-toggle-password="new_password"
                                aria-pressed="false"
                                class="absolute inset-y-0 right-0 px-3 text-xs font-medium text-slate-500 hover:text-slate-700">
                            Show
                        </button>
                    </div>
                    <p id="new_password_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['new_password']) ? '' : 'hidden' ?>">
                        <?= Html::e($errors['new_password'] ?? '') ?>
                    </p>
                    <ul id="change-pw-rules" class="mt-2 grid grid-cols-2 gap-1 text-xs text-slate-500">
                        <li data-rule="length">&#9675; 8+ characters</li>
                        <li data-rule="upper">&#9675; One uppercase</li>
                        <li data-rule="lower">&#9675; One lowercase</li>
                        <li data-rule="digit">&#9675; One number</li>
                    </ul>
                </div>

                <div>
                    <label for="confirm_new_password" class="block text-sm font-medium text-slate-700">
                        Confirm new password <span class="text-rose-600" aria-hidden="true">*</span>
                    </label>
                    <div class="relative mt-1.5">
                        <input type="password"
                               id="confirm_new_password"
                               name="confirm_password"
                               required
                               autocomplete="new-password"
                               aria-invalid="<?= isset($errors['confirm_password']) ? 'true' : 'false' ?>"
                               aria-describedby="confirm_new_password_error"
                               class="block w-full h-10 rounded-lg border pr-16 pl-3 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= isset($errors['confirm_password']) ? 'border-rose-500' : 'border-slate-300 focus:border-indigo-500' ?>">
                        <button type="button"
                                data-toggle-password="confirm_new_password"
                                aria-pressed="false"
                                class="absolute inset-y-0 right-0 px-3 text-xs font-medium text-slate-500 hover:text-slate-700">
                            Show
                        </button>
                    </div>
                    <p id="confirm_new_password_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['confirm_password']) ? '' : 'hidden' ?>">
                        <?= Html::e($errors['confirm_password'] ?? '') ?>
                    </p>
                </div>

                <button type="submit"
                        class="inline-flex h-10 items-center justify-center rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                    <?= $hasPassword ? 'Update password' : 'Set password' ?>
                </button>
            </form>
        </div>

        <!-- Connected Accounts (Google OAuth) -->
        <div class="rounded-xl border border-slate-200 bg-white p-6 space-y-4 lg:col-span-2">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-slate-50">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" aria-hidden="true">
                            <path fill="#4285F4" d="M23.745 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-8.97z"/>
                            <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24z"/>
                            <path fill="#FBBC05" d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14z"/>
                            <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96z"/>
                        </svg>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="text-base font-semibold text-slate-900">Google Account</h2>
                            <?php if ($googleAccount !== null): ?>
                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700">
                                    Connected
                                </span>
                            <?php else: ?>
                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600">
                                    Not connected
                                </span>
                            <?php endif; ?>
                        </div>
                        <p class="text-sm text-slate-500">
                            <?php if ($googleAccount !== null): ?>
                                Linked to <span class="font-medium text-slate-700"><?= Html::e((string) $googleAccount['provider_email']) ?></span>
                            <?php elseif ($googleEnabled): ?>
                                Connect your Google account for one-click sign-in.
                            <?php else: ?>
                                Google Sign-In is not configured in the server environment.
                            <?php endif; ?>
                        </p>
                    </div>
                </div>

                <div class="flex flex-col items-start gap-1.5 sm:items-end">
                    <?php if ($googleAccount !== null): ?>
                        <form method="POST" action="<?= Html::e(Url::to('/profile/google/disconnect')) ?>">
                            <?= Html::csrfField() ?>
                            <button type="submit"
                                    <?= $hasPassword ? '' : 'disabled' ?>
                                    class="inline-flex h-9 items-center justify-center rounded-lg border border-rose-300 bg-white px-3.5 text-sm font-medium text-rose-700 hover:bg-rose-50 disabled:cursor-not-allowed disabled:opacity-50">
                                Disconnect Google
                            </button>
                        </form>
                        <?php if (!$hasPassword): ?>
                            <p class="text-xs text-amber-700">Set a local password above before disconnecting Google.</p>
                        <?php endif; ?>
                    <?php elseif ($googleEnabled): ?>
                        <form method="POST" action="<?= Html::e(Url::to('/profile/google/connect')) ?>">
                            <?= Html::csrfField() ?>
                            <button type="submit"
                                    data-google-auth-btn
                                    class="inline-flex h-9 items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-3.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                                <span data-google-auth-label>Connect Google</span>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>
