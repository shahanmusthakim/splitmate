<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Data-access model for the `settlements` table.
 *
 * All queries use PDO prepared statements. Only settlements with
 * status = 'confirmed' reduce outstanding debts.
 */
final class Settlement
{
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_PENDING = 'pending';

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
        int $groupId,
        int $paidBy,
        int $paidTo,
        string $amountDecimal,
        string $settlementDate,
        int $createdBy,
        string $status = self::STATUS_CONFIRMED
    ): int {
        $stmt = $this->db()->prepare(
            'INSERT INTO settlements (group_id, paid_by, paid_to, amount, settlement_date, created_by, status)
             VALUES (:group_id, :paid_by, :paid_to, :amount, :settlement_date, :created_by, :status)'
        );
        $stmt->execute([
            'group_id'        => $groupId,
            'paid_by'         => $paidBy,
            'paid_to'         => $paidTo,
            'amount'          => $amountDecimal,
            'settlement_date' => $settlementDate,
            'created_by'      => $createdBy,
            'status'          => $status,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /**
     * List settlements recorded inside a single group, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForGroup(int $groupId, int $limit = 50): array
    {
        $stmt = $this->db()->prepare(
            'SELECT s.id, s.group_id, s.paid_by, s.paid_to, s.amount,
                    s.settlement_date, s.created_by, s.status, s.created_at,
                    sender.full_name AS paid_by_name,
                    receiver.full_name AS paid_to_name
             FROM settlements s
             INNER JOIN users sender ON sender.id = s.paid_by
             INNER JOIN users receiver ON receiver.id = s.paid_to
             WHERE s.group_id = :group_id
             ORDER BY s.settlement_date DESC, s.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':group_id', $groupId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * List settlements across all groups where the user is an active member.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForUser(int $userId, ?int $groupId = null, string $direction = 'all'): array
    {
        $where = [
            "gm.user_id = :member_user_id",
            "gm.status = 'active'",
        ];
        $params = ['member_user_id' => $userId];

        if ($groupId !== null && $groupId > 0) {
            $where[] = 's.group_id = :group_id';
            $params['group_id'] = $groupId;
        }

        if ($direction === 'paid') {
            $where[] = 's.paid_by = :dir_user_id';
            $params['dir_user_id'] = $userId;
        } elseif ($direction === 'received') {
            $where[] = 's.paid_to = :dir_user_id';
            $params['dir_user_id'] = $userId;
        }

        $whereSql = implode(' AND ', $where);
        $stmt = $this->db()->prepare(
            "SELECT s.id, s.group_id, s.paid_by, s.paid_to, s.amount,
                    s.settlement_date, s.status, s.created_at,
                    g.name AS group_name, g.currency_code,
                    sender.full_name AS paid_by_name,
                    receiver.full_name AS paid_to_name
             FROM settlements s
             INNER JOIN `groups` g ON g.id = s.group_id
             INNER JOIN group_members gm ON gm.group_id = g.id
             INNER JOIN users sender ON sender.id = s.paid_by
             INNER JOIN users receiver ON receiver.id = s.paid_to
             WHERE {$whereSql}
             ORDER BY s.settlement_date DESC, s.id DESC"
        );
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * Load all settlements for a group (newest first) for CSV export.
     *
     * @return array<int, array<string, mixed>>
     */
    public function allForGroup(int $groupId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT s.amount, s.settlement_date, s.status,
                    sender.full_name AS paid_by_name,
                    receiver.full_name AS paid_to_name
             FROM settlements s
             INNER JOIN users sender ON sender.id = s.paid_by
             INNER JOIN users receiver ON receiver.id = s.paid_to
             WHERE s.group_id = :group_id
             ORDER BY s.settlement_date DESC, s.id DESC'
        );
        $stmt->execute(['group_id' => $groupId]);

        return $stmt->fetchAll();
    }
}
