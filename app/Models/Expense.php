<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Data-access model for the `expenses` table.
 * All queries use PDO prepared statements exclusively.
 */
final class Expense
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_REVERSED = 'reversed';

    public const CATEGORIES = [
        'food',
        'electricity',
        'gas',
        'internet',
        'rent',
        'transportation',
        'maintenance',
        'supplies',
        'other',
    ];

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
        ?int $paidBy,
        string $description,
        string $amountDecimal,
        string $expenseDate,
        int $createdBy,
        ?int $financialPeriodId = null,
        string $category = 'other'
    ): int {
        $resolvedCategory = $category !== '' ? $category : 'other';

        $stmt = $this->db()->prepare(
            "INSERT INTO expenses
                (group_id, paid_by, financial_period_id, category, description, amount, expense_date, status, created_by)
             VALUES
                (:group_id, :paid_by, :financial_period_id, :category, :description, :amount, :expense_date, 'active', :created_by)"
        );
        $stmt->execute([
            'group_id'            => $groupId,
            'paid_by'             => $paidBy,
            'financial_period_id' => $financialPeriodId,
            'category'            => $resolvedCategory,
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
            "SELECT e.id, e.group_id, e.paid_by, e.financial_period_id, e.category,
                    e.description, e.amount, e.expense_date, e.status,
                    e.created_by, e.created_at, e.updated_by, e.updated_at,
                    e.reversed_by, e.reversed_at, e.reversal_reason,
                    COALESCE(payer.full_name, 'Group Balance') AS paid_by_name,
                    creator.full_name AS created_by_name,
                    upd.full_name AS updated_by_name,
                    rev.full_name AS reversed_by_name,
                    fp.period_key, fp.label AS period_label
             FROM expenses e
             LEFT JOIN users payer ON payer.id = e.paid_by
             INNER JOIN users creator ON creator.id = e.created_by
             LEFT JOIN users upd ON upd.id = e.updated_by
             LEFT JOIN users rev ON rev.id = e.reversed_by
             LEFT JOIN financial_periods fp ON fp.id = e.financial_period_id
             WHERE e.id = :id
             LIMIT 1" . $this->lockClause($forUpdate)
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function update(
        int $id,
        ?int $paidBy,
        string $description,
        string $amountDecimal,
        string $expenseDate,
        ?int $updatedBy = null,
        ?int $financialPeriodId = null,
        ?string $category = null
    ): void {
        $sets = [
            'paid_by = :paid_by',
            'description = :description',
            'amount = :amount',
            'expense_date = :expense_date',
        ];
        $params = [
            'paid_by'      => $paidBy,
            'description'  => $description,
            'amount'       => $amountDecimal,
            'expense_date' => $expenseDate,
            'id'           => $id,
        ];

        if ($updatedBy !== null) {
            $sets[] = 'updated_by = :updated_by';
            $sets[] = 'updated_at = CURRENT_TIMESTAMP';
            $params['updated_by'] = $updatedBy;
        }

        if ($financialPeriodId !== null) {
            $sets[] = 'financial_period_id = :financial_period_id';
            $params['financial_period_id'] = $financialPeriodId;
        }

        if ($category !== null && $category !== '') {
            $sets[] = 'category = :category';
            $params['category'] = $category;
        }

        $sql = 'UPDATE expenses SET ' . implode(', ', $sets) . ' WHERE id = :id';
        $stmt = $this->db()->prepare($sql);
        $stmt->execute($params);
    }

    public function reverse(int $id, int $reversedBy, ?string $reason = null): void
    {
        $stmt = $this->db()->prepare(
            "UPDATE expenses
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

    public function delete(int $id): void
    {
        $stmt = $this->db()->prepare('DELETE FROM expenses WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * Paginate and filter expenses belonging to a specific group.
     *
     * @param array{q?: string, paid_by?: int|string|null, date_from?: string, date_to?: string, category?: string, period_id?: int|string, include_reversed?: bool} $filters
     * @return array{items: array<int, array<string, mixed>>, total: int, total_cents: int, page: int, per_page: int, total_pages: int}
     */
    public function paginateForGroup(int $groupId, array $filters = [], int $page = 1, int $perPage = 10): array
    {
        $where = ['e.group_id = :group_id'];
        $params = ['group_id' => $groupId];

        if (empty($filters['include_reversed'])) {
            $where[] = "e.status = 'active'";
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            // Use '!' as LIKE escape character so MariaDB, MySQL, and SQLite treat literals identically.
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q);
            $where[] = "e.description LIKE :q ESCAPE '!'";
            $params['q'] = '%' . $escaped . '%';
        }

        $paidByFilter = $filters['paid_by'] ?? null;
        if ($paidByFilter === 'group') {
            $where[] = 'e.paid_by IS NULL';
        } elseif (is_int($paidByFilter) && $paidByFilter > 0) {
            $where[] = 'e.paid_by = :paid_by';
            $params['paid_by'] = $paidByFilter;
        } elseif (is_string($paidByFilter) && ctype_digit($paidByFilter) && (int) $paidByFilter > 0) {
            $where[] = 'e.paid_by = :paid_by';
            $params['paid_by'] = (int) $paidByFilter;
        }

        if (!empty($filters['category']) && is_string($filters['category'])) {
            $where[] = 'e.category = :category';
            $params['category'] = $filters['category'];
        }

        if (!empty($filters['period_id'])) {
            $periodId = (int) $filters['period_id'];
            if ($periodId > 0) {
                $where[] = 'e.financial_period_id = :period_id';
                $params['period_id'] = $periodId;
            }
        }

        if (!empty($filters['date_from'])) {
            $where[] = 'e.expense_date >= :date_from';
            $params['date_from'] = $filters['date_from'];
        }

        if (!empty($filters['date_to'])) {
            $where[] = 'e.expense_date <= :date_to';
            $params['date_to'] = $filters['date_to'];
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $this->db()->prepare(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM(ROUND(e.amount * 100)), 0) AS total_cents
             FROM expenses e
             WHERE {$whereSql}"
        );
        $countStmt->execute($params);
        $summary = $countStmt->fetch() ?: ['cnt' => 0, 'total_cents' => 0];

        $total = (int) $summary['cnt'];
        $totalCents = (int) $summary['total_cents'];
        $perPage = max(1, min(50, $perPage));
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $listStmt = $this->db()->prepare(
            "SELECT e.id, e.group_id, e.paid_by, e.financial_period_id, e.category,
                    e.description, e.amount, e.expense_date, e.status,
                    e.created_by, e.created_at, e.updated_by, e.updated_at,
                    e.reversed_by, e.reversed_at, e.reversal_reason,
                    COALESCE(payer.full_name, 'Group Balance') AS paid_by_name,
                    creator.full_name AS created_by_name,
                    fp.period_key, fp.label AS period_label
             FROM expenses e
             LEFT JOIN users payer ON payer.id = e.paid_by
             INNER JOIN users creator ON creator.id = e.created_by
             LEFT JOIN financial_periods fp ON fp.id = e.financial_period_id
             WHERE {$whereSql}
             ORDER BY e.expense_date DESC, e.id DESC
             LIMIT :limit OFFSET :offset"
        );

        foreach ($params as $key => $val) {
            $listStmt->bindValue(':' . $key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $listStmt->execute();

        return [
            'items'       => $listStmt->fetchAll(),
            'total'       => $total,
            'total_cents' => $totalCents,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * Load all active expenses for a group (unpaginated, newest first) for CSV export.
     *
     * @return array<int, array<string, mixed>>
     */
    public function allForGroup(int $groupId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT e.id, e.paid_by, e.financial_period_id, e.category,
                    e.description, e.amount, e.expense_date,
                    COALESCE(payer.full_name, 'Group Balance') AS paid_by_name,
                    fp.period_key
             FROM expenses e
             LEFT JOIN users payer ON payer.id = e.paid_by
             LEFT JOIN financial_periods fp ON fp.id = e.financial_period_id
             WHERE e.group_id = :group_id AND e.status = 'active'
             ORDER BY e.expense_date DESC, e.id DESC"
        );
        $stmt->execute(['group_id' => $groupId]);

        return $stmt->fetchAll();
    }
}
