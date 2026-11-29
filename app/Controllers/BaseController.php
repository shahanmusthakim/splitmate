<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Session;
use App\Core\Url;

/**
 * Shared controller helpers for redirects and flashed validation state.
 */
abstract class BaseController
{
    protected function redirect(string $path): void
    {
        if (!headers_sent()) {
            header('Location: ' . Url::to($path));
        }

        if (!defined('SPLITMATE_TESTING')) {
            exit;
        }
    }

    /**
     * Redirect back to a form with field errors and safe old input.
     *
     * @param array<string, string> $errors
     * @param array<string, mixed> $oldInput
     */
    protected function redirectWithErrors(string $path, array $errors, array $oldInput = [], ?string $flashError = null): void
    {
        if ($errors !== []) {
            Session::flashErrors($errors);
        }

        if ($oldInput !== []) {
            Session::flashOldInput($oldInput);
        }

        if ($flashError !== null && $flashError !== '') {
            Session::flash('error', $flashError);
        }

        $this->redirect($path);
    }
}
