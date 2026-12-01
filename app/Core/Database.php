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
            self::$connection = new PDO(
                $dsn,
                $config['username'],
                $config['password'],
                self::buildPdoOptions($config)
            );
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
     * Build PDO connection options including optional TLS/SSL for hosted cloud MySQL.
     *
     * @param array<string, mixed> $config
     * @return array<int, mixed>
     */
    public static function buildPdoOptions(array $config): array
    {
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        $sslMode = strtolower(trim((string) ($config['ssl_mode'] ?? 'disabled')));
        if ($sslMode === '' || $sslMode === 'disabled' || $sslMode === 'off') {
            return $options;
        }

        $sslCa = self::resolveSslCaPath(trim((string) ($config['ssl_ca'] ?? '')));
        if ($sslCa !== null && defined('PDO::MYSQL_ATTR_SSL_CA')) {
            $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
        }

        if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $verify = ($sslMode === 'verify_ca' || $sslMode === 'verify_identity')
                ? true
                : (bool) ($config['ssl_verify'] ?? ($sslMode !== 'skip_verify'));
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = $verify;
        }

        return $options;
    }

    private static function resolveSslCaPath(string $ca): ?string
    {
        if ($ca === '') {
            foreach (['/etc/ssl/certs/ca-certificates.crt', '/etc/pki/tls/certs/ca-bundle.crt'] as $systemCa) {
                if (is_file($systemCa)) {
                    return $systemCa;
                }
            }

            return null;
        }

        if (str_contains($ca, 'BEGIN CERTIFICATE')) {
            $pem = str_replace('\n', "\n", $ca);
            $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'splitmate-db-ca-' . sha1($pem) . '.pem';
            if (!is_file($path)) {
                @file_put_contents($path, $pem);
                @chmod($path, 0600);
            }

            return $path;
        }

        return is_file($ca) ? $ca : null;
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
