<?php

declare(strict_types=1);

namespace App\Core;

use App\Helpers\JsonResponse;
use ErrorException;
use Throwable;

/**
 * Centralized error handling.
 *
 * - PHP warnings/notices are converted into exceptions.
 * - Every uncaught exception ends up in handleException().
 * - Unexpected errors (500) are logged with full details, but users only
 *   see a generic message. Paths, SQL and stack traces are never shown
 *   unless APP_DEBUG=true on a local machine.
 * - API requests receive the standard JSON error shape; pages receive
 *   the views/errors/error.php template.
 */
final class ErrorHandler
{
    private static bool $debug = false;
    private static string $viewsPath = '';

    public static function register(string $viewsPath): void
    {
        self::$viewsPath = $viewsPath;

        error_reporting(E_ALL);
        ini_set('display_errors', '0');          // XAMPP's php.ini enables this by default.
        ini_set('display_startup_errors', '0');
        ini_set('zend.exception_ignore_args', '1'); // Keep arguments (e.g. passwords) out of stack traces.

        set_error_handler([self::class, 'handleError']);
        set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'handleShutdown']);
    }

    public static function setDebug(bool $debug): void
    {
        self::$debug = $debug;
    }

    public static function handleError(int $severity, string $message, string $file, int $line): bool
    {
        if (!(error_reporting() & $severity)) {
            return false; // Error suppressed with @.
        }

        throw new ErrorException($message, 0, $severity, $file, $line);
    }

    public static function handleException(Throwable $exception): void
    {
        $status = $exception instanceof HttpException ? $exception->getStatus() : 500;

        if ($status >= 500) {
            Logger::error(get_class($exception) . ': ' . $exception->getMessage(), [
                'file'  => $exception->getFile(),
                'line'  => $exception->getLine(),
                'trace' => $exception->getTraceAsString(),
            ]);
        }

        // Only HttpException messages are written for users; anything else is hidden.
        $message = $exception instanceof HttpException
            ? $exception->getMessage()
            : HttpException::defaultMessage(500);

        self::render($status, $message, $exception);
    }

    public static function handleShutdown(): void
    {
        $error = error_get_last();
        $fatal = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];

        if ($error !== null && in_array($error['type'], $fatal, true)) {
            self::handleException(
                new ErrorException($error['message'], 0, $error['type'], $error['file'], $error['line'])
            );
        }
    }

    private static function render(int $status, string $message, Throwable $exception): void
    {
        // Throw away any half-rendered page.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        if (!headers_sent()) {
            http_response_code($status);
        }

        $debugDetails = self::$debug
            ? sprintf('%s: %s in %s:%d', get_class($exception), $exception->getMessage(), $exception->getFile(), $exception->getLine())
            : null;

        try {
            if (Request::capture()->wantsJson()) {
                JsonResponse::error($message, $status, [], $debugDetails);
                return;
            }

            $template = self::$viewsPath . '/errors/error.php';
            (static function (string $__template, int $status, string $message, ?string $debugDetails): void {
                require $__template;
            })($template, $status, $message, $debugDetails);
        } catch (Throwable $renderFailure) {
            // Last resort: plain text, still without internal details.
            Logger::error('Error page failed to render: ' . $renderFailure->getMessage());
            echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        }
    }
}
