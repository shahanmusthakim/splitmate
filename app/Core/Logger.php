<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Writes log entries to storage/logs/app-YYYY-MM-DD.log.
 *
 * storage/ is outside public/, so log files can never be downloaded.
 * Context keys that look sensitive (password, token, ...) are redacted.
 */
final class Logger
{
    private const SENSITIVE_KEYS = ['password', 'password_hash', 'token', '_csrf', 'secret'];

    private static string $directory = '';

    public static function init(string $directory): void
    {
        self::$directory = $directory;
    }

    /** @param array<string, mixed> $context */
    public static function error(string $message, array $context = []): void
    {
        self::write('ERROR', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function warning(string $message, array $context = []): void
    {
        self::write('WARNING', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function info(string $message, array $context = []): void
    {
        self::write('INFO', $message, $context);
    }

    /** @param array<string, mixed> $context */
    private static function write(string $level, string $message, array $context): void
    {
        if (self::$directory === '') {
            return;
        }

        if (!is_dir(self::$directory)) {
            @mkdir(self::$directory, 0775, true);
        }

        $line = sprintf('[%s] %s: %s', date('Y-m-d H:i:s'), $level, $message);

        if ($context !== []) {
            $line .= ' ' . json_encode(
                self::redact($context),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR
            );
        }

        // Logging must never break the request, so failures are silenced.
        @file_put_contents(
            self::$directory . DIRECTORY_SEPARATOR . 'app-' . date('Y-m-d') . '.log',
            $line . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private static function redact(array $context): array
    {
        foreach ($context as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SENSITIVE_KEYS, true)) {
                $context[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $context[$key] = self::redact($value);
            }
        }

        return $context;
    }
}
