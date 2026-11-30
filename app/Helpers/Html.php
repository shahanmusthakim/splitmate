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

    /** "Alice Johnson" -> "AJ" (used for avatar circles). */
    public static function initials(string $name): string
    {
        $initials = '';
        foreach (array_slice(preg_split('/\s+/', trim($name)) ?: [], 0, 2) as $part) {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
        }

        return $initials !== '' ? $initials : '?';
    }

    /** Format a database timestamp/date for display, e.g. "Nov 29, 2026". */
    public static function date(?string $value): string
    {
        $timestamp = $value !== null ? strtotime($value) : false;

        return $timestamp !== false ? date('M j, Y', $timestamp) : '';
    }
}
