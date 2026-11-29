<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Core\Csrf;

/**
 * Small HTML escaping and form helpers for views (NFR-07).
 */
final class Html
{
    /** Escape untrusted text for safe output inside HTML. */
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
    }

    /** Hidden CSRF input for standard HTML forms. */
    public static function csrfField(): string
    {
        return '<input type="hidden" name="' . self::e(Csrf::FIELD) . '" value="' . self::e(Csrf::token()) . '">';
    }

    /** Meta tag so JavaScript Fetch calls can read the CSRF token. */
    public static function csrfMeta(): string
    {
        return '<meta name="csrf-token" content="' . self::e(Csrf::token()) . '">';
    }
}
