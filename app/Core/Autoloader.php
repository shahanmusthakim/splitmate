<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Minimal PSR-4 style autoloader.
 *
 * Maps the "App\" namespace to the app/ directory, e.g.
 *   App\Core\Router            -> app/Core/Router.php
 *   App\Controllers\HomeController -> app/Controllers/HomeController.php
 *
 * This replaces Composer's autoloader because the project has no
 * third-party PHP dependencies.
 */
final class Autoloader
{
    private const PREFIX = 'App\\';

    public static function register(string $appDirectory): void
    {
        spl_autoload_register(static function (string $class) use ($appDirectory): void {
            if (strncmp($class, self::PREFIX, strlen(self::PREFIX)) !== 0) {
                return; // Not one of our classes.
            }

            $relative = substr($class, strlen(self::PREFIX));
            $file = $appDirectory . DIRECTORY_SEPARATOR
                . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';

            if (is_file($file)) {
                require $file;
            }
        });
    }
}
