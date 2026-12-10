<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use DateTimeImmutable;
use PDO;

/**
 * Data-access model for the `financial_periods` table.
 */
final class FinancialPeriod
{
    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED = 'closed';
    public const STATUSES = [self::STATUS_OPEN, self::STATUS_CLOSED];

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
        string $periodKey,
        string $label,
        string $startDate,
        string $endDate,
        int $createdBy
    ): int {
        $stmt = $this->db()->prepare(
            "INSERT INTO financial_periods (group_id, period_key, label, start_date, end_date, status, created_by)
             VALUES (:group_id, :period_key, :label, :start_date, :end_date, 'open', :created_by)"
        );
        $stmt->execute([
            'group_id'   => $groupId,
            'period_key' => $periodKey,
            'label'      => $label,
            'start_date' => $startDate,
            'end_date'   => $endDate,
            'created_by' => $createdBy,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id, bool $forUpdate = false): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT fp.id, fp.group_id, fp.period_key, fp.label, fp.start_date, fp.end_date,
                    fp.status, fp.published_at, fp.published_by, fp.closed_at, fp.closed_by,
                    fp.created_by, fp.created_at,
                    creator.full_name AS created_by_name,
                    publisher.full_name AS published_by_name,
                    closer.full_name AS closed_by_name
             FROM financial_periods fp
             INNER JOIN users creator ON creator.id = fp.created_by
             LEFT JOIN users publisher ON publisher.id = fp.published_by
             LEFT JOIN users closer ON closer.id = fp.closed_by
             WHERE fp.id = :id
             LIMIT 1' . $this->lockClause($forUpdate)
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findByGroupAndKey(int $groupId, string $periodKey, bool $forUpdate = false): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT fp.id, fp.group_id, fp.period_key, fp.label, fp.start_date, fp.end_date,
                    fp.status, fp.published_at, fp.published_by, fp.closed_at, fp.closed_by,
                    fp.created_by, fp.created_at
             FROM financial_periods fp
             WHERE fp.group_id = :group_id AND fp.period_key = :period_key
             LIMIT 1' . $this->lockClause($forUpdate)
        );
        $stmt->execute(['group_id' => $groupId, 'period_key' => $periodKey]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * Resolve or automatically create the YYYY-MM period row for a given calendar date.
     *
     * @return array<string, mixed>
     */
    public function findOrCreateForDate(int $groupId, string $date, int $createdBy, bool $forUpdate = false): array
    {
        $dt = new DateTimeImmutable($date);
        $periodKey = $dt->format('Y-m');

        $existing = $this->findByGroupAndKey($groupId, $periodKey, $forUpdate);
        if ($existing !== null) {
            return $existing;
        }

        $this->create(
            $groupId,
            $periodKey,
            $dt->format('F Y'),
            $dt->format('Y-m-01'),
            $dt->format('Y-m-t'),
            $createdBy
        );

        /** @var array<string, mixed> $created */
        $created = $this->findByGroupAndKey($groupId, $periodKey, $forUpdate);

        return $created;
    }

    /** @return array<int, array<string, mixed>> */
    public function listForGroup(int $groupId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT fp.id, fp.group_id, fp.period_key, fp.label, fp.start_date, fp.end_date,
                    fp.status, fp.published_at, fp.published_by, fp.closed_at, fp.closed_by,
                    fp.created_by, fp.created_at,
                    creator.full_name AS created_by_name,
                    publisher.full_name AS published_by_name,
                    closer.full_name AS closed_by_name
             FROM financial_periods fp
             INNER JOIN users creator ON creator.id = fp.created_by
             LEFT JOIN users publisher ON publisher.id = fp.published_by
             LEFT JOIN users closer ON closer.id = fp.closed_by
             WHERE fp.group_id = :group_id
             ORDER BY fp.period_key DESC, fp.id DESC'
        );
        $stmt->execute(['group_id' => $groupId]);

        return $stmt->fetchAll();
    }

    public function markPublished(int $id, int $publishedBy): void
    {
        $stmt = $this->db()->prepare(
            'UPDATE financial_periods
             SET published_at = CURRENT_TIMESTAMP,
                 published_by = :published_by
             WHERE id = :id'
        );
        $stmt->execute([
            'published_by' => $publishedBy,
            'id'           => $id,
        ]);
    }

    public function close(int $id, int $closedBy): void
    {
        $stmt = $this->db()->prepare(
            "UPDATE financial_periods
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
            "UPDATE financial_periods
             SET status = 'open',
                 closed_at = NULL,
                 closed_by = NULL
             WHERE id = :id"
        );
        $stmt->execute(['id' => $id]);
    }
}
