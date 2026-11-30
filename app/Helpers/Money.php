<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Float-free decimal monetary helper.
 *
 * All calculations convert currency strings directly into integer minor
 * units (cents) via string parsing, avoiding binary floating-point drift.
 */
final class Money
{
    public const MAX_CENTS = 99_999_999; // $999,999.99 (fits DECIMAL(10,2))

    private const SYMBOLS = [
        'USD' => '$',
        'CAD' => 'CA$',
        'AUD' => 'A$',
        'EUR' => '€',
        'GBP' => '£',
        'BDT' => '৳',
        'INR' => '₹',
    ];

    /**
     * Parse a decimal amount string (e.g. "67.50", "100", "0.05") into positive integer cents.
     * Returns null if invalid, zero/negative, >2 decimal places, or above MAX_CENTS.
     */
    public static function parsePositiveCents(mixed $raw): ?int
    {
        if (is_int($raw)) {
            return ($raw >= 1 && $raw * 100 <= self::MAX_CENTS) ? $raw * 100 : null;
        }

        if (!is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);
        if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $trimmed)) {
            return null;
        }

        $parts = explode('.', $trimmed, 2);
        $wholeStr = ltrim($parts[0], '0');
        $wholeStr = $wholeStr === '' ? '0' : $wholeStr;

        if (strlen($wholeStr) > 6) {
            return null; // > 999,999
        }

        $fracStr = str_pad($parts[1] ?? '', 2, '0', STR_PAD_RIGHT);
        $cents = ((int) $wholeStr * 100) + (int) $fracStr;

        if ($cents < 1 || $cents > self::MAX_CENTS) {
            return null;
        }

        return $cents;
    }

    /**
     * Convert an existing database DECIMAL(10,2) string into signed integer cents without floats.
     */
    public static function fromDecimalString(string $decimal): int
    {
        $trimmed = trim($decimal);
        $negative = str_starts_with($trimmed, '-');
        $unsigned = ltrim($trimmed, '+-');

        $parts = explode('.', $unsigned, 2);
        $whole = (int) $parts[0];
        $frac = (int) substr(str_pad($parts[1] ?? '', 2, '0', STR_PAD_RIGHT), 0, 2);
        $cents = ($whole * 100) + $frac;

        return $negative ? -$cents : $cents;
    }

    /**
     * Format integer cents as an exact two-decimal string for SQL/JSON storage (e.g. "33.34").
     */
    public static function toDecimal(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($abs, 100), $abs % 100);
    }

    /**
     * Format integer cents for display with currency symbol and thousands separators.
     */
    public static function format(int $cents, string $currencyCode = 'USD'): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);
        $whole = (string) intdiv($abs, 100);
        $frac = sprintf('%02d', $abs % 100);
        $grouped = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole);

        $code = strtoupper($currencyCode);
        $prefix = self::SYMBOLS[$code] ?? ($code . ' ');

        return $sign . $prefix . $grouped . '.' . $frac;
    }
}
