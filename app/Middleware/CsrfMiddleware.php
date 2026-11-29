<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Request;

/**
 * Rejects state-changing requests (POST, PUT, PATCH, DELETE) that do not
 * carry a valid CSRF token. Applied globally in App::run(), so a new
 * route can never forget it.
 */
final class CsrfMiddleware implements Middleware
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function handle(Request $request): void
    {
        if (in_array($request->method(), self::SAFE_METHODS, true)) {
            return;
        }

        $token = $request->input(Csrf::FIELD) ?? $request->header(Csrf::HEADER);

        if (!is_string($token) || !Csrf::validate($token)) {
            throw new HttpException(403, 'Invalid request. Please refresh the page and try again.');
        }
    }
}
