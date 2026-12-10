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
    public const STATUS_ACTIVE = 'active';
    public const STATUS_REVERSED = 'reversed';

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
        int $createdBy,
        ?int $financialPeriodId = null,
        ?string $paymentMethod = null
    ): int {
        $stmt = $this->db()->prepare(
            "INSERT INTO group_deposits
                (group_id, user_id, financial_period_id, amount, payment_method, note, deposit_date, status, created_by)
             VALUES
                (:group_id, :user_id, :financial_period_id, :amount, :payment_method, :note, :deposit_date, 'active', :created_by)"
        );
        $stmt->execute([
            'group_id'            => $groupId,
            'user_id'             => $userId,
            'financial_period_id' => $financialPeriodId,
            'amount'              => $amountDecimal,
            'payment_method'      => $paymentMethod,
            'note'                => $note,
            'deposit_date'        => $depositDate,
            'created_by'          => $createdBy,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id, bool $forUpdate = false): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT d.id, d.group_id, d.user_id, d.financial_period_id, d.amount, d.payment_method,
                    d.note, d.deposit_date, d.status, d.created_by, d.created_at,
                    d.updated_by, d.updated_at, d.reversed_by, d.reversed_at, d.reversal_reason,
                    member.full_name AS member_name,
                    creator.full_name AS created_by_name,
                    upd.full_name AS updated_by_name,
                    rev.full_name AS reversed_by_name,
                    fp.period_key, fp.label AS period_label
             FROM group_deposits d
             INNER JOIN users member ON member.id = d.user_id
             INNER JOIN users creator ON creator.id = d.created_by
             LEFT JOIN users upd ON upd.id = d.updated_by
             LEFT JOIN users rev ON rev.id = d.reversed_by
             LEFT JOIN financial_periods fp ON fp.id = d.financial_period_id
             WHERE d.id = :id
             LIMIT 1' . $this->lockClause($forUpdate)
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function update(
        int $id,
        int $userId,
        string $amountDecimal,
        string $depositDate,
        int $updatedBy,
        ?int $financialPeriodId = null,
        ?string $paymentMethod = null,
        ?string $note = null
    ): void {
        $stmt = $this->db()->prepare(
            'UPDATE group_deposits
             SET user_id = :user_id,
                 financial_period_id = :financial_period_id,
                 amount = :amount,
                 payment_method = :payment_method,
                 note = :note,
                 deposit_date = :deposit_date,
                 updated_by = :updated_by,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );
        $stmt->execute([
            'user_id'             => $userId,
            'financial_period_id' => $financialPeriodId,
            'amount'              => $amountDecimal,
            'payment_method'      => $paymentMethod,
            'note'                => $note,
            'deposit_date'        => $depositDate,
            'updated_by'          => $updatedBy,
            'id'                  => $id,
        ]);
    }

    public function reverse(int $id, int $reversedBy, ?string $reason = null): void
    {
        $stmt = $this->db()->prepare(
            "UPDATE group_deposits
             SET status = 'reversed',
                 reversed_by = :reversed_by,
                 reversed_at = CURRENT_TIMESTAMP,
                 reversal_reason = :reason
             WHERE id = :id"
        );
        $stmt->execute([
            'reversed_by' => $reversedBy,
            'reason'      => $reason,
            'id'          => $id,
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public function listForGroup(
        int $groupId,
        int $limit = 100,
        bool $includeReversed = false,
        ?int $periodId = null
    ): array {
        $where = ['d.group_id = :group_id'];
        $params = ['group_id' => $groupId];

        if (!$includeReversed) {
            $where[] = "d.status = 'active'";
        }
        if ($periodId !== null) {
            $where[] = 'd.financial_period_id = :period_id';
            $params['period_id'] = $periodId;
        }

        $whereSql = implode(' AND ', $where);
        $stmt = $this->db()->prepare(
            "SELECT d.id, d.group_id, d.user_id, d.financial_period_id, d.amount, d.payment_method,
                    d.note, d.deposit_date, d.status, d.created_by, d.created_at,
                    d.updated_by, d.updated_at, d.reversed_by, d.reversed_at, d.reversal_reason,
                    member.full_name AS member_name,
                    creator.full_name AS created_by_name,
                    fp.period_key, fp.label AS period_label
             FROM group_deposits d
             INNER JOIN users member ON member.id = d.user_id
             INNER JOIN users creator ON creator.id = d.created_by
             LEFT JOIN financial_periods fp ON fp.id = d.financial_period_id
             WHERE {$whereSql}
             ORDER BY d.deposit_date DESC, d.id DESC
             LIMIT :limit"
        );
        foreach ($params as $key => $val) {
            $stmt->bindValue(':' . $key, $val, PDO::PARAM_INT);
        }
        $stmt->bindValue(':limit', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function allForGroup(int $groupId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT d.id, d.user_id, d.financial_period_id, d.amount, d.payment_method, d.note,
                    d.deposit_date, d.status, member.full_name AS member_name,
                    fp.period_key
             FROM group_deposits d
             INNER JOIN users member ON member.id = d.user_id
             LEFT JOIN financial_periods fp ON fp.id = d.financial_period_id
             WHERE d.group_id = :group_id AND d.status = 'active'
             ORDER BY d.deposit_date DESC, d.id DESC"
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
     * Exact pool fund totals in integer cents (total active deposits, active pool expenses, available balance).
     *
     * @return array{total_deposits_cents: int, total_pool_expenses_cents: int, available_cents: int}
     */
    public function poolSummary(int $groupId, ?int $excludeExpenseId = null, bool $forUpdate = false): array
    {
        $lock = $this->lockClause($forUpdate);

        $depStmt = $this->db()->prepare(
            "SELECT amount FROM group_deposits WHERE group_id = :group_id AND status = 'active'{$lock}"
        );
        $depStmt->execute(['group_id' => $groupId]);
        $totalDepositsCents = 0;
        foreach ($depStmt->fetchAll() as $row) {
            $totalDepositsCents += Money::fromDecimalString((string) $row['amount']);
        }

        $sql = "SELECT amount FROM expenses WHERE group_id = :group_id AND paid_by IS NULL AND status = 'active'";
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

    /**
     * Member-wise active deposit totals mapped as user_id => exact integer cents.
     *
     * @return array<int, int>
     */
    public function memberTotalsForGroup(int $groupId, ?int $periodId = null): array
    {
        $sql = "SELECT user_id, amount FROM group_deposits WHERE group_id = :group_id AND status = 'active'";
        $params = ['group_id' => $groupId];

        if ($periodId !== null) {
            $sql .= ' AND financial_period_id = :period_id';
            $params['period_id'] = $periodId;
        }

        $stmt = $this->db()->prepare($sql);
        $stmt->execute($params);

        $totals = [];
        foreach ($stmt->fetchAll() as $row) {
            $uid = (int) $row['user_id'];
            $totals[$uid] = ($totals[$uid] ?? 0) + Money::fromDecimalString((string) $row['amount']);
        }

        return $totals;
    }
}
