<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Core\Url;

/**
 * Ensures the visitor is authenticated before accessing a protected route.
 *
 * - API / Fetch requests receive HTTP 401 JSON via ErrorHandler.
 * - Browser page requests are redirected to /login with a friendly notice.
 */
final class AuthMiddleware implements Middleware
{
    public function handle(Request $request): void
    {
        if (Auth::check()) {
            // Prevent browser back-button caching of private financial pages after logout.
            if (!headers_sent()) {
                header('Cache-Control: no-store, no-cache, must-revalidate');
                header('Pragma: no-cache');
            }
            return;
        }

        if ($request->wantsJson()) {
            throw new HttpException(401, 'Please log in to continue.');
        }

        Session::flash('warning', 'Please log in to continue.');
        if (!headers_sent()) {
            header('Location: ' . Url::to('/login'));
        }

        if (!defined('SPLITMATE_TESTING')) {
            exit;
        }

        throw new HttpException(401, 'Please log in to continue.');
    }
}
