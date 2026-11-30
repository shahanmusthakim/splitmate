<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Helpers\Money;
use PDO;

/**
 * Data-access model for the `expense_splits` table.
 */
final class ExpenseSplit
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

    /**
     * Insert all participant splits for an expense.
     *
     * @param array<int, int> $sharesInCents Map of [user_id => share_cents]
     */
    public function insertMany(int $expenseId, array $sharesInCents): void
    {
        $stmt = $this->db()->prepare(
            'INSERT INTO expense_splits (expense_id, user_id, amount)
             VALUES (:expense_id, :user_id, :amount)'
        );

        foreach ($sharesInCents as $userId => $cents) {
            $stmt->execute([
                'expense_id' => $expenseId,
                'user_id'    => $userId,
                'amount'     => Money::toDecimal($cents),
            ]);
        }
    }

    /**
     * Replace all splits for an expense inside an active transaction.
     *
     * @param array<int, int> $sharesInCents
     */
    public function replaceForExpense(int $expenseId, array $sharesInCents): void
    {
        $del = $this->db()->prepare('DELETE FROM expense_splits WHERE expense_id = :expense_id');
        $del->execute(['expense_id' => $expenseId]);

        $this->insertMany($expenseId, $sharesInCents);
    }

    /** @return array<int, array<string, mixed>> */
    public function forExpense(int $expenseId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT es.id, es.expense_id, es.user_id, es.amount, u.full_name, u.email
             FROM expense_splits es
             INNER JOIN users u ON u.id = es.user_id
             WHERE es.expense_id = :expense_id
             ORDER BY es.id ASC'
        );
        $stmt->execute(['expense_id' => $expenseId]);

        return $stmt->fetchAll();
    }

    /**
     * Batch-load splits for multiple expenses to avoid N+1 queries.
     *
     * @param array<int, int> $expenseIds
     * @return array<int, array<int, array<string, mixed>>> Map of [expense_id => rows]
     */
    public function forExpenses(array $expenseIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $expenseIds)));
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db()->prepare(
            "SELECT es.id, es.expense_id, es.user_id, es.amount, u.full_name
             FROM expense_splits es
             INNER JOIN users u ON u.id = es.user_id
             WHERE es.expense_id IN ({$placeholders})
             ORDER BY es.id ASC"
        );
        $stmt->execute($ids);

        $grouped = [];
        foreach ($stmt->fetchAll() as $row) {
            $grouped[(int) $row['expense_id']][] = $row;
        }

        return $grouped;
    }
}
