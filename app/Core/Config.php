<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Loads every config/*.php file into memory and exposes values with
 * dot notation, e.g. Config::get('database.host').
 *
 * Each config file returns a plain PHP array and may read values from Env.
 */
final class Config
{
    /** @var array<string, mixed> */
    private static array $items = [];

    public static function load(string $directory): void
    {
        foreach (glob($directory . DIRECTORY_SEPARATOR . '*.php') ?: [] as $file) {
            $values = require $file;

            if (is_array($values)) {
                self::$items[basename($file, '.php')] = $values;
            }
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$items;

        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }
}
