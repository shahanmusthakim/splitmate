<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Data-access model for `membership_history` (late-joiner and stint eligibility tracking).
 */
final class MembershipHistory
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

    public function recordJoin(
        int $groupId,
        int $userId,
        string $role,
        string $effectiveFrom,
        ?int $addedBy = null,
        ?string $note = null
    ): int {
        $stmt = $this->db()->prepare(
            'INSERT INTO membership_history (group_id, user_id, role, effective_from, effective_to, added_by, note)
             VALUES (:group_id, :user_id, :role, :effective_from, NULL, :added_by, :note)'
        );
        $stmt->execute([
            'group_id'       => $groupId,
            'user_id'        => $userId,
            'role'           => $role,
            'effective_from' => $effectiveFrom,
            'added_by'       => $addedBy,
            'note'           => $note,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    public function closeActiveStint(
        int $groupId,
        int $userId,
        string $effectiveTo,
        ?int $removedBy = null,
        ?string $note = null
    ): void {
        $stmt = $this->db()->prepare(
            'UPDATE membership_history
             SET effective_to = CASE
                     WHEN effective_from > :eff_to_cmp THEN effective_from
                     ELSE :eff_to_val
                 END,
                 removed_by = :removed_by,
                 note = COALESCE(:note, note)
             WHERE group_id = :group_id
               AND user_id = :user_id
               AND effective_to IS NULL'
        );
        $stmt->execute([
            'eff_to_cmp' => $effectiveTo,
            'eff_to_val' => $effectiveTo,
            'removed_by' => $removedBy,
            'note'       => $note,
            'group_id'   => $groupId,
            'user_id'    => $userId,
        ]);
    }

    public function updateRoleOnActiveStint(int $groupId, int $userId, string $role): void
    {
        $stmt = $this->db()->prepare(
            'UPDATE membership_history
             SET role = :role
             WHERE group_id = :group_id
               AND user_id = :user_id
               AND effective_to IS NULL'
        );
        $stmt->execute([
            'role'     => $role,
            'group_id' => $groupId,
            'user_id'  => $userId,
        ]);
    }

    /** @return array<string, mixed>|null */
    public function activeStintForUser(int $groupId, int $userId): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, group_id, user_id, role, effective_from, effective_to, added_by, removed_by, note, created_at
             FROM membership_history
             WHERE group_id = :group_id
               AND user_id = :user_id
               AND effective_to IS NULL
             ORDER BY effective_from DESC, id DESC
             LIMIT 1'
        );
        $stmt->execute(['group_id' => $groupId, 'user_id' => $userId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listForGroup(int $groupId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT mh.id, mh.group_id, mh.user_id, mh.role, mh.effective_from, mh.effective_to,
                    mh.added_by, mh.removed_by, mh.note, mh.created_at,
                    u.full_name, u.email,
                    adder.full_name AS added_by_name,
                    remover.full_name AS removed_by_name
             FROM membership_history mh
             INNER JOIN users u ON u.id = mh.user_id
             LEFT JOIN users adder ON adder.id = mh.added_by
             LEFT JOIN users remover ON remover.id = mh.removed_by
             WHERE mh.group_id = :group_id
             ORDER BY mh.effective_from ASC, mh.id ASC'
        );
        $stmt->execute(['group_id' => $groupId]);

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function listForUserInGroup(int $groupId, int $userId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, group_id, user_id, role, effective_from, effective_to, added_by, removed_by, note, created_at
             FROM membership_history
             WHERE group_id = :group_id AND user_id = :user_id
             ORDER BY effective_from ASC, id ASC'
        );
        $stmt->execute(['group_id' => $groupId, 'user_id' => $userId]);

        return $stmt->fetchAll();
    }

    public function isEligibleOnDate(int $groupId, int $userId, string $date): bool
    {
        $stmt = $this->db()->prepare(
            'SELECT 1
             FROM membership_history
             WHERE group_id = :group_id
               AND user_id = :user_id
               AND effective_from <= :d_from
               AND (effective_to IS NULL OR effective_to >= :d_to)
             LIMIT 1'
        );
        $stmt->execute([
            'group_id' => $groupId,
            'user_id'  => $userId,
            'd_from'   => $date,
            'd_to'     => $date,
        ]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Distinct members whose membership stint covers $date (eligible for expenses on that date).
     *
     * @return array<int, array<string, mixed>>
     */
    public function eligibleUsersOnDate(int $groupId, string $date): array
    {
        $stmt = $this->db()->prepare(
            'SELECT u.id AS user_id,
                    u.full_name,
                    u.email,
                    MIN(mh.effective_from) AS effective_from
             FROM membership_history mh
             INNER JOIN users u ON u.id = mh.user_id
             WHERE mh.group_id = :group_id
               AND mh.effective_from <= :d_from
               AND (mh.effective_to IS NULL OR mh.effective_to >= :d_to)
             GROUP BY u.id, u.full_name, u.email
             ORDER BY u.full_name ASC'
        );
        $stmt->execute([
            'group_id' => $groupId,
            'd_from'   => $date,
            'd_to'     => $date,
        ]);

        return $stmt->fetchAll();
    }
}
