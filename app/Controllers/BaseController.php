<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Session;
use App\Core\Url;
use App\Helpers\JsonResponse;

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

    /**
     * Send a service result either as JSON (Fetch requests) or as a
     * flash message + redirect (normal form posts).
     *
     * @param array{success: bool, message: string, errors?: array<string, string>, status?: int} $result
     * @param array<string, mixed> $data Extra JSON data on success
     * @param array<string, mixed> $oldInput Form input to refill after a failure
     */
    protected function respond(
        Request $request,
        array $result,
        string $successPath,
        string $failurePath,
        array $data = [],
        array $oldInput = []
    ): void {
        if ($request->wantsJson()) {
            if ($result['success']) {
                JsonResponse::success(array_merge(['message' => $result['message']], $data));
            } else {
                JsonResponse::error($result['message'], $result['status'] ?? 422, $result['errors'] ?? []);
            }
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
            $this->redirect($successPath);
            return;
        }

        $this->redirectWithErrors($failurePath, $result['errors'] ?? [], $oldInput, $result['message']);
    }
}
