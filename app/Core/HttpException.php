<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * An expected HTTP error (403, 404, 405, ...) whose message is safe to
 * show to the user. Thrown from anywhere; rendered by ErrorHandler.
 */
class HttpException extends RuntimeException
{
    public function __construct(private int $status, string $message = '')
    {
        parent::__construct($message !== '' ? $message : self::defaultMessage($status), $status);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public static function defaultMessage(int $status): string
    {
        return match ($status) {
            400 => 'The request could not be processed.',
            401 => 'Please log in to continue.',
            403 => 'You do not have permission to perform this action.',
            404 => 'The page you requested could not be found.',
            405 => 'This action is not allowed on this page.',
            422 => 'Please correct the highlighted fields.',
            503 => 'The service is temporarily unavailable. Please try again later.',
            default => 'An unexpected error occurred. Please try again later.',
        };
    }
}
