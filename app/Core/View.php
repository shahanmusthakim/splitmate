<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Minimal PHP view renderer with layout and partial support.
 *
 * Views live under views/ (outside public/) and receive only the data
 * explicitly passed to render() or partial().
 */
final class View
{
    private static string $viewsPath = '';

    public static function init(string $viewsPath): void
    {
        self::$viewsPath = rtrim($viewsPath, '/\\');
    }

    /** @param array<string, mixed> $data */
    public static function render(string $template, array $data = [], ?string $layout = 'layouts/main'): void
    {
        $content = self::capture($template, $data);

        if ($layout === null) {
            echo $content;
            return;
        }

        $data['content'] = $content;
        echo self::capture($layout, $data);
    }

    /** @param array<string, mixed> $data */
    public static function partial(string $template, array $data = []): void
    {
        echo self::capture($template, $data);
    }

    /** @param array<string, mixed> $data */
    private static function capture(string $template, array $data): string
    {
        $clean = str_replace(['..', '\\'], ['', '/'], ltrim($template, '/'));
        $file = self::$viewsPath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean) . '.php';

        if (!is_file($file)) {
            throw new RuntimeException("View template not found: {$clean}");
        }

        $renderInIsolatedScope = static function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            require $__file;
            return (string) ob_get_clean();
        };

        return $renderInIsolatedScope($file, $data);
    }
}
