<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use SessionHandlerInterface;

/**
 * PDO-backed PHP session handler for stateless/serverless environments (e.g. Vercel).
 *
 * Uses prepared statements exclusively and portable MySQL/SQLite upsert syntax
 * so login state and CSRF tokens survive across serverless invocations.
 */
final class DbSessionHandler implements SessionHandlerInterface
{
    private ?PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo;
    }

    private function db(): PDO
    {
        return $this->pdo ??= Database::connection();
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $stmt = $this->db()->prepare('SELECT payload FROM sessions WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $payload = $stmt->fetchColumn();

        return is_string($payload) ? $payload : '';
    }

    public function write(string $id, string $data): bool
    {
        $driver = $this->db()->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sql = $driver === 'mysql'
            ? 'INSERT INTO sessions (id, payload, last_activity)
               VALUES (:id, :payload, :last_activity)
               ON DUPLICATE KEY UPDATE payload = VALUES(payload), last_activity = VALUES(last_activity)'
            : 'INSERT OR REPLACE INTO sessions (id, payload, last_activity)
               VALUES (:id, :payload, :last_activity)';

        $stmt = $this->db()->prepare($sql);

        return $stmt->execute([
            'id'            => $id,
            'payload'       => $data,
            'last_activity' => time(),
        ]);
    }

    public function destroy(string $id): bool
    {
        $stmt = $this->db()->prepare('DELETE FROM sessions WHERE id = :id');

        return $stmt->execute(['id' => $id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $stmt = $this->db()->prepare('DELETE FROM sessions WHERE last_activity < :cutoff');
        $stmt->execute(['cutoff' => time() - $max_lifetime]);

        return $stmt->rowCount();
    }
}
