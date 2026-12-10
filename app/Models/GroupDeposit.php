<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Helpers\Money;
use PDO;

/**
 * Data-access model for the `group_deposits` table (shared group pool funds).
 */
final class GroupDeposit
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

    private function lockClause(bool $forUpdate): string
    {
        if (!$forUpdate) {
            return '';
        }

        return $this->db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    }

    public function create(
        int $groupId,
        int $userId,
        string $amountDecimal,
        ?string $note,
        string $depositDate,
        int $createdBy
    ): int {
        $stmt = $this->db()->prepare(
            'INSERT INTO group_deposits (group_id, user_id, amount, note, deposit_date, created_by)
             VALUES (:group_id, :user_id, :amount, :note, :deposit_date, :created_by)'
        );
        $stmt->execute([
            'group_id'     => $groupId,
            'user_id'      => $userId,
            'amount'       => $amountDecimal,
            'note'         => $note,
            'deposit_date' => $depositDate,
            'created_by'   => $createdBy,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT d.id, d.group_id, d.user_id, d.amount, d.note, d.deposit_date,
                    d.created_by, d.created_at,
                    member.full_name AS member_name,
                    creator.full_name AS created_by_name
             FROM group_deposits d
             INNER JOIN users member ON member.id = d.user_id
             INNER JOIN users creator ON creator.id = d.created_by
             WHERE d.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listForGroup(int $groupId, int $limit = 100): array
    {
        $stmt = $this->db()->prepare(
            'SELECT d.id, d.group_id, d.user_id, d.amount, d.note, d.deposit_date,
                    d.created_by, d.created_at,
                    member.full_name AS member_name,
                    creator.full_name AS created_by_name
             FROM group_deposits d
             INNER JOIN users member ON member.id = d.user_id
             INNER JOIN users creator ON creator.id = d.created_by
             WHERE d.group_id = :group_id
             ORDER BY d.deposit_date DESC, d.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':group_id', $groupId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function allForGroup(int $groupId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT d.id, d.user_id, d.amount, d.note, d.deposit_date, member.full_name AS member_name
             FROM group_deposits d
             INNER JOIN users member ON member.id = d.user_id
             WHERE d.group_id = :group_id
             ORDER BY d.deposit_date DESC, d.id DESC'
        );
        $stmt->execute(['group_id' => $groupId]);

        return $stmt->fetchAll();
    }

    public function delete(int $id): void
    {
        $stmt = $this->db()->prepare('DELETE FROM group_deposits WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * Exact pool fund totals in integer cents (total deposits, pool expenses, available balance).
     *
     * @return array{total_deposits_cents: int, total_pool_expenses_cents: int, available_cents: int}
     */
    public function poolSummary(int $groupId, ?int $excludeExpenseId = null, bool $forUpdate = false): array
    {
        $lock = $this->lockClause($forUpdate);

        $depStmt = $this->db()->prepare(
            "SELECT amount FROM group_deposits WHERE group_id = :group_id{$lock}"
        );
        $depStmt->execute(['group_id' => $groupId]);
        $totalDepositsCents = 0;
        foreach ($depStmt->fetchAll() as $row) {
            $totalDepositsCents += Money::fromDecimalString((string) $row['amount']);
        }

        $sql = 'SELECT amount FROM expenses WHERE group_id = :group_id AND paid_by IS NULL';
        $params = ['group_id' => $groupId];
        if ($excludeExpenseId !== null) {
            $sql .= ' AND id != :exclude_id';
            $params['exclude_id'] = $excludeExpenseId;
        }
        $expStmt = $this->db()->prepare($sql . $lock);
        $expStmt->execute($params);

        $totalPoolExpensesCents = 0;
        foreach ($expStmt->fetchAll() as $row) {
            $totalPoolExpensesCents += Money::fromDecimalString((string) $row['amount']);
        }

        return [
            'total_deposits_cents'      => $totalDepositsCents,
            'total_pool_expenses_cents' => $totalPoolExpensesCents,
            'available_cents'           => $totalDepositsCents - $totalPoolExpensesCents,
        ];
    }
}
