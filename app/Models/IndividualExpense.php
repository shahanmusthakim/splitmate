<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Helpers\Money;
use PDO;

/**
 * Data-access model for `individual_expenses` (fines, penalties, extra bills, custom charges).
 */
final class IndividualExpense
{
    public const TYPE_FINE = 'fine';
    public const TYPE_PENALTY = 'penalty';
    public const TYPE_EXTRA_BILL = 'extra_bill';
    public const TYPE_CUSTOM = 'custom';
    public const TYPES = [
        self::TYPE_FINE,
        self::TYPE_PENALTY,
        self::TYPE_EXTRA_BILL,
        self::TYPE_CUSTOM,
    ];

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
        ?int $financialPeriodId,
        string $expenseType,
        string $description,
        string $amountDecimal,
        string $expenseDate,
        int $createdBy
    ): int {
        $stmt = $this->db()->prepare(
            "INSERT INTO individual_expenses
                (group_id, user_id, financial_period_id, expense_type, description, amount, expense_date, status, created_by)
             VALUES
                (:group_id, :user_id, :financial_period_id, :expense_type, :description, :amount, :expense_date, 'active', :created_by)"
        );
        $stmt->execute([
            'group_id'            => $groupId,
            'user_id'             => $userId,
            'financial_period_id' => $financialPeriodId,
            'expense_type'        => $expenseType,
            'description'         => $description,
            'amount'              => $amountDecimal,
            'expense_date'        => $expenseDate,
            'created_by'          => $createdBy,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id, bool $forUpdate = false): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT ie.id, ie.group_id, ie.user_id, ie.financial_period_id, ie.expense_type,
                    ie.description, ie.amount, ie.expense_date, ie.status,
                    ie.created_by, ie.created_at, ie.updated_by, ie.updated_at,
                    ie.reversed_by, ie.reversed_at, ie.reversal_reason,
                    member.full_name AS member_name,
                    creator.full_name AS created_by_name,
                    upd.full_name AS updated_by_name,
                    rev.full_name AS reversed_by_name,
                    fp.period_key, fp.label AS period_label
             FROM individual_expenses ie
             INNER JOIN users member ON member.id = ie.user_id
             INNER JOIN users creator ON creator.id = ie.created_by
             LEFT JOIN users upd ON upd.id = ie.updated_by
             LEFT JOIN users rev ON rev.id = ie.reversed_by
             LEFT JOIN financial_periods fp ON fp.id = ie.financial_period_id
             WHERE ie.id = :id
             LIMIT 1' . $this->lockClause($forUpdate)
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function update(
        int $id,
        int $userId,
        ?int $financialPeriodId,
        string $expenseType,
        string $description,
        string $amountDecimal,
        string $expenseDate,
        int $updatedBy
    ): void {
        $stmt = $this->db()->prepare(
            'UPDATE individual_expenses
             SET user_id = :user_id,
                 financial_period_id = :financial_period_id,
                 expense_type = :expense_type,
                 description = :description,
                 amount = :amount,
                 expense_date = :expense_date,
                 updated_by = :updated_by,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );
        $stmt->execute([
            'user_id'             => $userId,
            'financial_period_id' => $financialPeriodId,
            'expense_type'        => $expenseType,
            'description'         => $description,
            'amount'              => $amountDecimal,
            'expense_date'        => $expenseDate,
            'updated_by'          => $updatedBy,
            'id'                  => $id,
        ]);
    }

    public function reverse(int $id, int $reversedBy, ?string $reason = null): void
    {
        $stmt = $this->db()->prepare(
            "UPDATE individual_expenses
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
        ?int $userId = null,
        ?int $periodId = null,
        bool $includeReversed = false,
        int $limit = 100
    ): array {
        $where = ['ie.group_id = :group_id'];
        $params = ['group_id' => $groupId];

        if (!$includeReversed) {
            $where[] = "ie.status = 'active'";
        }
        if ($userId !== null) {
            $where[] = 'ie.user_id = :user_id';
            $params['user_id'] = $userId;
        }
        if ($periodId !== null) {
            $where[] = 'ie.financial_period_id = :period_id';
            $params['period_id'] = $periodId;
        }

        $whereSql = implode(' AND ', $where);
        $stmt = $this->db()->prepare(
            "SELECT ie.id, ie.group_id, ie.user_id, ie.financial_period_id, ie.expense_type,
                    ie.description, ie.amount, ie.expense_date, ie.status,
                    ie.created_by, ie.created_at, ie.updated_by, ie.updated_at,
                    ie.reversed_by, ie.reversed_at, ie.reversal_reason,
                    member.full_name AS member_name,
                    creator.full_name AS created_by_name,
                    fp.period_key, fp.label AS period_label
             FROM individual_expenses ie
             INNER JOIN users member ON member.id = ie.user_id
             INNER JOIN users creator ON creator.id = ie.created_by
             LEFT JOIN financial_periods fp ON fp.id = ie.financial_period_id
             WHERE {$whereSql}
             ORDER BY ie.expense_date DESC, ie.id DESC
             LIMIT :limit"
        );

        foreach ($params as $key => $val) {
            $stmt->bindValue(':' . $key, $val, PDO::PARAM_INT);
        }
        $stmt->bindValue(':limit', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function sumActiveForGroup(int $groupId, ?int $periodId = null): int
    {
        $sql = "SELECT amount FROM individual_expenses WHERE group_id = :group_id AND status = 'active'";
        $params = ['group_id' => $groupId];

        if ($periodId !== null) {
            $sql .= ' AND financial_period_id = :period_id';
            $params['period_id'] = $periodId;
        }

        $stmt = $this->db()->prepare($sql);
        $stmt->execute($params);

        $totalCents = 0;
        foreach ($stmt->fetchAll() as $row) {
            $totalCents += Money::fromDecimalString((string) $row['amount']);
        }

        return $totalCents;
    }

    /** @return array<int, int> Map of user_id => exact integer cents */
    public function memberTotalsForGroup(int $groupId, ?int $periodId = null): array
    {
        $sql = "SELECT user_id, amount FROM individual_expenses WHERE group_id = :group_id AND status = 'active'";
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
