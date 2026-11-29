<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\User;

/**
 * Manages the authenticated user in the current session.
 *
 * Only the user ID is kept in the session; full profile data is loaded
 * from the database on demand so deleted or updated accounts are always
 * reflected immediately.
 */
final class Auth
{
    private const SESSION_USER_ID = '_auth_user_id';

    /** @var array<string, mixed>|null */
    private static ?array $cachedUser = null;
    private static bool $resolved = false;

    /**
     * Log a user in and prevent session fixation / pre-login CSRF reuse.
     */
    public static function login(int $userId): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            Session::regenerate();
        }

        Session::set(self::SESSION_USER_ID, $userId);
        Csrf::regenerate();

        self::$cachedUser = null;
        self::$resolved = false;
    }

    public static function logout(): void
    {
        self::$cachedUser = null;
        self::$resolved = false;

        if (session_status() === PHP_SESSION_ACTIVE) {
            Session::destroy();
        } else {
            $_SESSION = [];
        }
    }

    public static function id(): ?int
    {
        $user = self::user();

        return $user !== null ? (int) $user['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    /** @return array<string, mixed>|null */
    public static function user(): ?array
    {
        if (self::$resolved) {
            return self::$cachedUser;
        }

        self::$resolved = true;
        $userId = Session::get(self::SESSION_USER_ID);

        if (!is_int($userId) && !ctype_digit((string) $userId)) {
            self::$cachedUser = null;
            return null;
        }

        $user = (new User())->findById((int) $userId);

        if ($user === null) {
            // Session references a missing user; clear it safely.
            Session::forget(self::SESSION_USER_ID);
            self::$cachedUser = null;
            return null;
        }

        self::$cachedUser = $user;

        return self::$cachedUser;
    }

    /** Reset per-request user cache (useful after profile update or in tests). */
    public static function resetCache(): void
    {
        self::$cachedUser = null;
        self::$resolved = false;
    }
}
