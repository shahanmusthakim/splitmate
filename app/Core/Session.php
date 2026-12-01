<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Secure session wrapper.
 *
 * Cookie hardening (NFR-06):
 *  - HttpOnly: JavaScript cannot read the session cookie (limits XSS impact).
 *  - Secure: cookie only sent over HTTPS when the site runs on HTTPS.
 *  - SameSite: cookie not sent on cross-site requests.
 *  - Strict mode: PHP rejects session IDs it did not create (session fixation).
 */
final class Session
{
    private const FLASH_KEY = '_flash';
    private const OLD_INPUT_KEY = '_old';
    private const ERRORS_KEY = '_errors';
    private const SUBMISSION_TOKENS_KEY = '_submission_tokens';

    /** @param array{name: string, samesite: string, driver?: string} $config */
    public static function start(array $config, bool $secure): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_httponly', '1');

        if (($config['driver'] ?? 'file') === 'database') {
            session_set_save_handler(new DbSessionHandler(), true);
        }

        $sameSite = in_array($config['samesite'], ['Strict', 'Lax'], true) ? $config['samesite'] : 'Strict';

        session_name($config['name']);
        session_set_cookie_params([
            'lifetime' => 0,       // Expires when the browser closes.
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => $sameSite,
        ]);

        session_start();
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, $_SESSION ?? []);
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /** Issue a new session ID. Call after login and privilege changes. */
    public static function regenerate(): void
    {
        session_regenerate_id(true);
    }

    /** Remove all session data and expire the cookie. Used on logout. */
    public static function destroy(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 3600,
                'path'     => $params['path'],
                'domain'   => $params['domain'],
                'secure'   => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'],
            ]);
        }

        session_destroy();
    }

    /** Store a one-time message shown on the next page load. */
    public static function flash(string $type, string $message): void
    {
        $_SESSION[self::FLASH_KEY][$type] = $message;
    }

    /** @return array<string, string> Flash messages, removed once read. */
    public static function pullFlashes(): array
    {
        $messages = $_SESSION[self::FLASH_KEY] ?? [];
        unset($_SESSION[self::FLASH_KEY]);

        return is_array($messages) ? $messages : [];
    }

    /**
     * Store safe form input across a validation redirect.
     * Sensitive fields (passwords, CSRF token) are stripped.
     *
     * @param array<string, mixed> $input
     */
    public static function flashOldInput(array $input): void
    {
        $blocked = ['password', 'password_confirmation', 'current_password', 'new_password', 'confirm_password', '_csrf'];
        $safe = [];

        foreach ($input as $key => $value) {
            if (!is_string($key) || in_array($key, $blocked, true)) {
                continue;
            }
            if (is_scalar($value)) {
                $safe[$key] = (string) $value;
            } elseif (is_array($value)) {
                $safe[$key] = array_values(array_map('strval', array_filter($value, 'is_scalar')));
            }
        }

        $_SESSION[self::OLD_INPUT_KEY] = $safe;
    }

    /** @return array<string, string|array<int, string>> */
    public static function pullOldInput(): array
    {
        $old = $_SESSION[self::OLD_INPUT_KEY] ?? [];
        unset($_SESSION[self::OLD_INPUT_KEY]);

        return is_array($old) ? $old : [];
    }

    /** @param array<string, string> $errors */
    public static function flashErrors(array $errors): void
    {
        $_SESSION[self::ERRORS_KEY] = $errors;
    }

    /** @return array<string, string> */
    public static function pullErrors(): array
    {
        $errors = $_SESSION[self::ERRORS_KEY] ?? [];
        unset($_SESSION[self::ERRORS_KEY]);

        return is_array($errors) ? $errors : [];
    }

    /** Generate and store a single-use token to prevent duplicate payment submissions. */
    public static function issueSubmissionToken(string $scope): string
    {
        $token = bin2hex(random_bytes(16));
        $bucket = $_SESSION[self::SUBMISSION_TOKENS_KEY][$scope] ?? [];
        if (!is_array($bucket)) {
            $bucket = [];
        }
        $bucket[$token] = true;
        // Bound stored tokens per scope so the session never grows unbounded.
        if (count($bucket) > 20) {
            $bucket = array_slice($bucket, -20, null, true);
        }
        $_SESSION[self::SUBMISSION_TOKENS_KEY][$scope] = $bucket;

        return $token;
    }

    /** Check whether a submission token is currently active without consuming it. */
    public static function hasSubmissionToken(string $scope, string $token): bool
    {
        return !empty($_SESSION[self::SUBMISSION_TOKENS_KEY][$scope][$token]);
    }

    /** Consume a single-use submission token after successful commit. */
    public static function consumeSubmissionToken(string $scope, string $token): void
    {
        unset($_SESSION[self::SUBMISSION_TOKENS_KEY][$scope][$token]);
    }
}
