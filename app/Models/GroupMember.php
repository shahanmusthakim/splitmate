<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Data-access model for the `group_members` table.
 *
 * Members are never deleted. Leaving or being removed sets
 * status = 'inactive', so historical expenses and settlements that
 * reference the user stay intact (business rule 7).
 */
final class GroupMember
{
    public const ROLE_ADMIN = 'admin';
    public const ROLE_MEMBER = 'member';
    public const ROLES = [self::ROLE_ADMIN, self::ROLE_MEMBER];

    private ?PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo;
    }

    private function db(): PDO
    {
        return $this->pdo ??= Database::connection();
    }

    /**
     * Row-level locks are only needed (and only supported) on MySQL.
     * The SQLite database used by the automated tests has no FOR UPDATE.
     */
    private function lockClause(bool $forUpdate): string
    {
        if (!$forUpdate) {
            return '';
        }

        return $this->db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    }

    /** @return array<string, mixed>|null Membership row in any status. */
    public function find(int $groupId, int $userId, bool $forUpdate = false): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, group_id, user_id, role, status, joined_at
             FROM group_members
             WHERE group_id = :group_id AND user_id = :user_id
             LIMIT 1' . $this->lockClause($forUpdate)
        );
        $stmt->execute(['group_id' => $groupId, 'user_id' => $userId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function add(int $groupId, int $userId, string $role): void
    {
        $stmt = $this->db()->prepare(
            "INSERT INTO group_members (group_id, user_id, role, status)
             VALUES (:group_id, :user_id, :role, 'active')"
        );
        $stmt->execute(['group_id' => $groupId, 'user_id' => $userId, 'role' => $role]);
    }

    /** Re-admit a former member by reusing their existing row (no duplicates). */
    public function reactivate(int $groupId, int $userId, string $role): void
    {
        $stmt = $this->db()->prepare(
            "UPDATE group_members
             SET status = 'active', role = :role, joined_at = CURRENT_TIMESTAMP
             WHERE group_id = :group_id AND user_id = :user_id"
        );
        $stmt->execute(['group_id' => $groupId, 'user_id' => $userId, 'role' => $role]);
    }

    public function deactivate(int $groupId, int $userId): void
    {
        $stmt = $this->db()->prepare(
            "UPDATE group_members
             SET status = 'inactive'
             WHERE group_id = :group_id AND user_id = :user_id"
        );
        $stmt->execute(['group_id' => $groupId, 'user_id' => $userId]);
    }

    public function setRole(int $groupId, int $userId, string $role): void
    {
        $stmt = $this->db()->prepare(
            'UPDATE group_members
             SET role = :role
             WHERE group_id = :group_id AND user_id = :user_id'
        );
        $stmt->execute(['group_id' => $groupId, 'user_id' => $userId, 'role' => $role]);
    }

    /**
     * Active members with their profile details, admins first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeMembers(int $groupId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT u.id AS user_id, u.full_name, u.email, gm.role, gm.joined_at
             FROM group_members gm
             INNER JOIN users u ON u.id = gm.user_id
             WHERE gm.group_id = :group_id AND gm.status = 'active'
             ORDER BY CASE WHEN gm.role = 'admin' THEN 0 ELSE 1 END, u.full_name"
        );
        $stmt->execute(['group_id' => $groupId]);

        return $stmt->fetchAll();
    }

    /**
     * Number of active members, optionally limited to one role.
     * With $forUpdate the matching rows stay locked until the transaction
     * ends, so two admins cannot remove each other at the same moment.
     */
    public function countActive(int $groupId, ?string $role = null, bool $forUpdate = false): int
    {
        $sql = "SELECT user_id FROM group_members WHERE group_id = :group_id AND status = 'active'";
        $params = ['group_id' => $groupId];

        if ($role !== null) {
            $sql .= ' AND role = :role';
            $params['role'] = $role;
        }

        $stmt = $this->db()->prepare($sql . $this->lockClause($forUpdate));
        $stmt->execute($params);

        return count($stmt->fetchAll());
    }
}
