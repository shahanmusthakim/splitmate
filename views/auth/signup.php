<?php

use App\Core\Url;
use App\Helpers\Html;

/** @var array<string, string> $errors */
/** @var array<string, string> $old */
?>
<section class="mx-auto max-w-md px-4 py-12 sm:px-6">
    <div class="rounded-xl border border-slate-200 bg-white p-6 sm:p-8 space-y-6">
        <div class="space-y-1">
            <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Create your account</h1>
            <p class="text-sm text-slate-500">Start splitting shared expenses with your group.</p>
        </div>

        <?php require BASE_PATH . '/views/partials/google-button.php'; ?>

        <form method="POST" action="<?= Html::e(Url::to('/signup')) ?>" data-validate-form="signup" novalidate class="space-y-4">
            <?= Html::csrfField() ?>

            <div>
                <label for="full_name" class="block text-sm font-medium text-slate-700">
                    Full name <span class="text-rose-600" aria-hidden="true">*</span>
                </label>
                <input type="text"
                       id="full_name"
                       name="full_name"
                       required
                       minlength="2"
                       maxlength="100"
                       autocomplete="name"
                       value="<?= Html::e($old['full_name'] ?? '') ?>"
                       aria-invalid="<?= isset($errors['full_name']) ? 'true' : 'false' ?>"
                       aria-describedby="full_name_error"
                       class="mt-1.5 block w-full h-10 rounded-lg border px-3 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= isset($errors['full_name']) ? 'border-rose-500' : 'border-slate-300 focus:border-indigo-500' ?>"
                       placeholder="e.g. Alice Johnson">
                <p id="full_name_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['full_name']) ? '' : 'hidden' ?>">
                    <?= Html::e($errors['full_name'] ?? '') ?>
                </p>
            </div>

            <div>
                <label for="email" class="block text-sm font-medium text-slate-700">
                    Email address <span class="text-rose-600" aria-hidden="true">*</span>
                </label>
                <input type="email"
                       id="email"
                       name="email"
                       required
                       maxlength="255"
                       autocomplete="email"
                       value="<?= Html::e($old['email'] ?? '') ?>"
                       aria-invalid="<?= isset($errors['email']) ? 'true' : 'false' ?>"
                       aria-describedby="email_error"
                       class="mt-1.5 block w-full h-10 rounded-lg border px-3 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= isset($errors['email']) ? 'border-rose-500' : 'border-slate-300 focus:border-indigo-500' ?>"
                       placeholder="you@example.com">
                <p id="email_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['email']) ? '' : 'hidden' ?>">
                    <?= Html::e($errors['email'] ?? '') ?>
                </p>
            </div>

            <div>
                <label for="password" class="block text-sm font-medium text-slate-700">
                    Password <span class="text-rose-600" aria-hidden="true">*</span>
                </label>
                <div class="relative mt-1.5">
                    <input type="password"
                           id="password"
                           name="password"
                           required
                           minlength="8"
                           autocomplete="new-password"
                           data-strength-target="signup-rules"
                           aria-invalid="<?= isset($errors['password']) ? 'true' : 'false' ?>"
                           aria-describedby="password_error signup-rules"
                           class="block w-full h-10 rounded-lg border pr-16 pl-3 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= isset($errors['password']) ? 'border-rose-500' : 'border-slate-300 focus:border-indigo-500' ?>"
                           placeholder="Minimum 8 characters">
                    <button type="button"
                            data-toggle-password="password"
                            aria-pressed="false"
                            class="absolute inset-y-0 right-0 px-3 text-xs font-medium text-slate-500 hover:text-slate-700">
                        Show
                    </button>
                </div>
                <p id="password_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['password']) ? '' : 'hidden' ?>">
                    <?= Html::e($errors['password'] ?? '') ?>
                </p>
                <ul id="signup-rules" class="mt-2 grid grid-cols-2 gap-1 text-xs text-slate-500">
                    <li data-rule="length">&#9675; 8+ characters</li>
                    <li data-rule="upper">&#9675; One uppercase</li>
                    <li data-rule="lower">&#9675; One lowercase</li>
                    <li data-rule="digit">&#9675; One number</li>
                </ul>
            </div>

            <div>
                <label for="confirm_password" class="block text-sm font-medium text-slate-700">
                    Confirm password <span class="text-rose-600" aria-hidden="true">*</span>
                </label>
                <div class="relative mt-1.5">
                    <input type="password"
                           id="confirm_password"
                           name="confirm_password"
                           required
                           autocomplete="new-password"
                           aria-invalid="<?= isset($errors['confirm_password']) ? 'true' : 'false' ?>"
                           aria-describedby="confirm_password_error"
                           class="block w-full h-10 rounded-lg border pr-16 pl-3 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 <?= isset($errors['confirm_password']) ? 'border-rose-500' : 'border-slate-300 focus:border-indigo-500' ?>"
                           placeholder="Re-enter your password">
                    <button type="button"
                            data-toggle-password="confirm_password"
                            aria-pressed="false"
                            class="absolute inset-y-0 right-0 px-3 text-xs font-medium text-slate-500 hover:text-slate-700">
                        Show
                    </button>
                </div>
                <p id="confirm_password_error" class="mt-1 text-xs text-rose-700 <?= isset($errors['confirm_password']) ? '' : 'hidden' ?>">
                    <?= Html::e($errors['confirm_password'] ?? '') ?>
                </p>
            </div>

            <button type="submit"
                    class="w-full h-11 rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:opacity-50">
                Create account
            </button>
        </form>

        <p class="text-center text-sm text-slate-600">
            Already have an account?
            <a href="<?= Html::e(Url::to('/login')) ?>" class="font-medium text-indigo-600 hover:underline">Log in</a>
        </p>
    </div>
</section>
