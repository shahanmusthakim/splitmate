<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Data-access model for the `groups` table.
 *
 * `groups` is a MySQL reserved word, so it is always written with backticks.
 * All queries use PDO prepared statements.
 */
final class Group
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

    public function create(string $name, ?string $description, int $createdBy, string $currencyCode): int
    {
        $stmt = $this->db()->prepare(
            'INSERT INTO `groups` (name, description, created_by, currency_code)
             VALUES (:name, :description, :created_by, :currency_code)'
        );
        $stmt->execute([
            'name'          => $name,
            'description'   => $description,
            'created_by'    => $createdBy,
            'currency_code' => $currencyCode,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, name, description, created_by, currency_code, created_at
             FROM `groups`
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * Acquire a row lock on the group inside an active MySQL transaction.
     * Serializes concurrent settlement attempts within the same group.
     */
    public function lockRow(int $id): void
    {
        if ($this->db()->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            return;
        }

        $stmt = $this->db()->prepare('SELECT id FROM `groups` WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $stmt->fetch();
    }

    public function update(int $id, string $name, ?string $description): void
    {
        $stmt = $this->db()->prepare(
            'UPDATE `groups`
             SET name = :name, description = :description
             WHERE id = :id'
        );
        $stmt->execute([
            'name'        => $name,
            'description' => $description,
            'id'          => $id,
        ]);
    }

    /**
     * Deletes the group. Memberships, expenses, splits and settlements are
     * removed by the ON DELETE CASCADE foreign keys (business rule BR-09).
     */
    public function delete(int $id): void
    {
        $stmt = $this->db()->prepare('DELETE FROM `groups` WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * Groups where the user is an *active* member, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForUser(int $userId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT g.id, g.name, g.description, g.currency_code, g.created_at,
                    gm.role,
                    (SELECT COUNT(*)
                       FROM group_members m
                      WHERE m.group_id = g.id AND m.status = 'active') AS member_count
             FROM `groups` g
             INNER JOIN group_members gm ON gm.group_id = g.id
             WHERE gm.user_id = :user_id AND gm.status = 'active'
             ORDER BY g.created_at DESC, g.id DESC"
        );
        $stmt->execute(['user_id' => $userId]);

        return $stmt->fetchAll();
    }
}
