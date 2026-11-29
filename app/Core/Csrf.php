<?php

declare(strict_types=1);

namespace App\Core;

/**
 * CSRF token helper (synchronizer token pattern).
 *
 * One random token is stored per session. Every state-changing request
 * must send it back, either as the "_csrf" form field or the
 * "X-CSRF-Token" header (used by Fetch API calls).
 */
final class Csrf
{
    public const FIELD = '_csrf';
    public const HEADER = 'X-CSRF-Token';

    private const SESSION_KEY = '_csrf_token';

    public static function token(): string
    {
        $token = Session::get(self::SESSION_KEY);

        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            Session::set(self::SESSION_KEY, $token);
        }

        return $token;
    }

    /** Replace the token. Call after login so a pre-login token cannot be reused. */
    public static function regenerate(): string
    {
        Session::forget(self::SESSION_KEY);

        return self::token();
    }

    public static function validate(?string $token): bool
    {
        $expected = Session::get(self::SESSION_KEY);

        return is_string($expected)
            && $expected !== ''
            && is_string($token)
            && hash_equals($expected, $token); // Constant-time comparison.
    }
}
