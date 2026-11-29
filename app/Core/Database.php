<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Centralized PDO connection.
 *
 * - One connection per request, created lazily on first use.
 * - Exceptions on every SQL error (no silent failures).
 * - Real prepared statements (emulation off), so values are always sent
 *   separately from the SQL text.
 * - transaction() wraps operations that must succeed or fail together.
 */
final class Database
{
    private static ?PDO $connection = null;

    /** Override the PDO instance (intended for automated tests). */
    public static function setConnection(?PDO $pdo): void
    {
        self::$connection = $pdo;
    }

    public static function connection(): PDO
    {
        if (self::$connection !== null) {
            return self::$connection;
        }

        $config = Config::get('database');

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $config['host'],
            $config['port'],
            $config['database'],
            $config['charset']
        );

        try {
            self::$connection = new PDO($dsn, $config['username'], $config['password'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $exception) {
            // Log the driver message (never contains the password) and throw a
            // new, generic exception. The original is deliberately not chained,
            // so its stack trace (which includes connection arguments) is never
            // logged or displayed.
            Logger::error('Database connection failed: ' . $exception->getMessage(), [
                'host'     => $config['host'],
                'port'     => $config['port'],
                'database' => $config['database'],
            ]);

            throw new RuntimeException('Could not connect to the database.');
        }

        return self::$connection;
    }

    /**
     * Runs $callback inside a transaction. Commits if it returns normally,
     * rolls back and re-throws if it throws.
     *
     * @template T
     * @param callable(PDO): T $callback
     * @return T
     */
    public static function transaction(callable $callback): mixed
    {
        $pdo = self::connection();
        $pdo->beginTransaction();

        try {
            $result = $callback($pdo);
            $pdo->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}
