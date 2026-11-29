<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Consistent JSON responses for Fetch API endpoints (NFR-13).
 *
 * Every response has the shape:
 *   { "success": true,  "data": ..., "error": null }
 *   { "success": false, "data": null, "error": { "message": "...", "fields": {...} } }
 */
final class JsonResponse
{
    public static function success(mixed $data = null, int $status = 200): void
    {
        self::send([
            'success' => true,
            'data'    => $data,
            'error'   => null,
        ], $status);
    }

    /** @param array<string, string> $fields */
    public static function error(
        string $message,
        int $status = 400,
        array $fields = [],
        ?string $debug = null
    ): void {
        $error = [
            'message' => $message,
            'fields'  => $fields === [] ? (object) [] : $fields,
        ];

        if ($debug !== null) {
            $error['debug'] = $debug;
        }

        self::send([
            'success' => false,
            'data'    => null,
            'error'   => $error,
        ], $status);
    }

    /** @param array<string, mixed> $payload */
    private static function send(array $payload, int $status): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=UTF-8');
        }

        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
