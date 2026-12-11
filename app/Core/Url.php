<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Builds URLs relative to where the app is mounted, so links work at
 * http://localhost/SplitMate/ as well as on a virtual host.
 */
final class Url
{
    private static string $basePath = '';

    public static function setBasePath(string $basePath): void
    {
        self::$basePath = rtrim($basePath, '/');
    }

    /** Url::to('/groups/1') -> "/SplitMate/groups/1" */
    public static function to(string $path = '/'): string
    {
        return self::$basePath . '/' . ltrim($path, '/');
    }

    /** Url::asset('css/app.css') -> "/SplitMate/assets/css/app.css?v=..." */
    public static function asset(string $path): string
    {
        $clean = ltrim($path, '/');
        $url = self::to('assets/' . $clean);
        if (defined('BASE_PATH')) {
            $full = BASE_PATH . '/public/assets/' . $clean;
            if (is_file($full)) {
                $url .= '?v=' . filemtime($full);
            }
        }

        return $url;
    }
}
