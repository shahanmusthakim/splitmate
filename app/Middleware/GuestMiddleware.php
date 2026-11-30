<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Url;

/**
 * Redirects already-authenticated users away from guest-only pages
 * (such as /login and /signup) to their dashboard.
 */
final class GuestMiddleware implements Middleware
{
    public function handle(Request $request): void
    {
        if (!Auth::check()) {
            return;
        }

        if ($request->wantsJson()) {
            throw new HttpException(400, 'You are already logged in.');
        }

        if (!headers_sent()) {
            header('Location: ' . Url::to('/dashboard'));
        }

        if (!defined('SPLITMATE_TESTING')) {
            exit;
        }

        throw new HttpException(302, 'Redirecting to dashboard.');
    }
}
