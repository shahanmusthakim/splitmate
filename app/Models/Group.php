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
    public const TYPE_ONE_TIME = 'one_time';
    public const TYPE_MONTHLY = 'monthly';
    public const TYPES = [self::TYPE_ONE_TIME, self::TYPE_MONTHLY];

    public const STATUS_ACTIVE = 'active';
    public const STATUS_CLOSED = 'closed';
    public const STATUSES = [self::STATUS_ACTIVE, self::STATUS_CLOSED];

    private ?PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo;
    }

    private function db(): PDO
    {
        return $this->pdo ??= Database::connection();
    }

    public function create(
        string $name,
        ?string $description,
        int $createdBy,
        string $currencyCode,
        string $groupType = self::TYPE_ONE_TIME,
        ?string $startDate = null,
        ?string $endDate = null
    ): int {
        $resolvedStartDate = ($startDate !== null && $startDate !== '') ? $startDate : date('Y-m-d');

        $stmt = $this->db()->prepare(
            "INSERT INTO `groups`
                (name, description, created_by, currency_code, group_type, start_date, end_date, status)
             VALUES
                (:name, :description, :created_by, :currency_code, :group_type, :start_date, :end_date, 'active')"
        );
        $stmt->execute([
            'name'          => $name,
            'description'   => $description,
            'created_by'    => $createdBy,
            'currency_code' => $currencyCode,
            'group_type'    => $groupType,
            'start_date'    => $resolvedStartDate,
            'end_date'      => $endDate,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, name, description, created_by, currency_code,
                    group_type, start_date, end_date, status, closed_at, closed_by, created_at
             FROM `groups`
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * Acquire a row lock on the group inside an active MySQL transaction
     * to serialize concurrent financial updates within the same group.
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

    public function updateLifecycle(int $id, string $name, ?string $description, ?string $endDate): void
    {
        $stmt = $this->db()->prepare(
            'UPDATE `groups`
             SET name = :name,
                 description = :description,
                 end_date = :end_date
             WHERE id = :id'
        );
        $stmt->execute([
            'name'        => $name,
            'description' => $description,
            'end_date'    => $endDate,
            'id'          => $id,
        ]);
    }

    public function close(int $id, int $closedBy): void
    {
        $stmt = $this->db()->prepare(
            "UPDATE `groups`
             SET status = 'closed',
                 closed_at = CURRENT_TIMESTAMP,
                 closed_by = :closed_by
             WHERE id = :id"
        );
        $stmt->execute([
            'closed_by' => $closedBy,
            'id'        => $id,
        ]);
    }

    public function reopen(int $id): void
    {
        $stmt = $this->db()->prepare(
            "UPDATE `groups`
             SET status = 'active',
                 closed_at = NULL,
                 closed_by = NULL
             WHERE id = :id"
        );
        $stmt->execute(['id' => $id]);
    }

    /**
     * Deletes the group. Memberships, deposits, expenses, splits, and individual charges are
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
            "SELECT g.id, g.name, g.description, g.currency_code,
                    g.group_type, g.start_date, g.end_date, g.status, g.closed_at, g.created_at,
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
