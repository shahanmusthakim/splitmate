<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Data-access model for `notifications` (user-scoped in-app notifications).
 */
final class Notification
{
    public const TYPE_DEPOSIT_CREATED = 'deposit_created';
    public const TYPE_DEPOSIT_UPDATED = 'deposit_updated';
    public const TYPE_DEPOSIT_REVERSED = 'deposit_reversed';

    public const TYPE_GROUP_EXPENSE_CREATED = 'group_expense_created';
    public const TYPE_GROUP_EXPENSE_UPDATED = 'group_expense_updated';
    public const TYPE_GROUP_EXPENSE_REVERSED = 'group_expense_reversed';

    public const TYPE_INDIVIDUAL_EXPENSE_CREATED = 'individual_expense_created';
    public const TYPE_INDIVIDUAL_EXPENSE_UPDATED = 'individual_expense_updated';
    public const TYPE_INDIVIDUAL_EXPENSE_REVERSED = 'individual_expense_reversed';

    public const TYPE_MONTHLY_REPORT_PUBLISHED = 'monthly_report_published';
    public const TYPE_GROUP_CLOSED = 'group_closed';
    public const TYPE_GROUP_REOPENED = 'group_reopened';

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
        int $userId,
        int $groupId,
        string $notificationType,
        string $title,
        string $message,
        ?string $relatedEntityType = null,
        ?int $relatedEntityId = null
    ): int {
        $stmt = $this->db()->prepare(
            'INSERT INTO notifications
                (user_id, group_id, notification_type, title, message, related_entity_type, related_entity_id, is_read)
             VALUES
                (:user_id, :group_id, :notification_type, :title, :message, :related_entity_type, :related_entity_id, 0)'
        );
        $stmt->execute([
            'user_id'             => $userId,
            'group_id'            => $groupId,
            'notification_type'   => $notificationType,
            'title'               => $title,
            'message'             => $message,
            'related_entity_type' => $relatedEntityType,
            'related_entity_id'   => $relatedEntityId,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /**
     * Broadcast the same notification to multiple recipient user IDs inside one prepared statement.
     *
     * @param int[] $userIds
     */
    public function createForUsers(
        array $userIds,
        int $groupId,
        string $notificationType,
        string $title,
        string $message,
        ?string $relatedEntityType = null,
        ?int $relatedEntityId = null
    ): int {
        $uniqueIds = array_values(array_unique(array_filter(
            array_map('intval', $userIds),
            static fn (int $uid): bool => $uid > 0
        )));

        if ($uniqueIds === []) {
            return 0;
        }

        $stmt = $this->db()->prepare(
            'INSERT INTO notifications
                (user_id, group_id, notification_type, title, message, related_entity_type, related_entity_id, is_read)
             VALUES
                (:user_id, :group_id, :notification_type, :title, :message, :related_entity_type, :related_entity_id, 0)'
        );

        $count = 0;
        foreach ($uniqueIds as $uid) {
            $stmt->execute([
                'user_id'             => $uid,
                'group_id'            => $groupId,
                'notification_type'   => $notificationType,
                'title'               => $title,
                'message'             => $message,
                'related_entity_type' => $relatedEntityType,
                'related_entity_id'   => $relatedEntityId,
            ]);
            $count++;
        }

        return $count;
    }

    public function unreadCountForUser(int $userId): int
    {
        $stmt = $this->db()->prepare(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = 0'
        );
        $stmt->execute(['user_id' => $userId]);

        return (int) $stmt->fetchColumn();
    }

    /** @return array<int, array<string, mixed>> */
    public function listForUser(
        int $userId,
        bool $unreadOnly = false,
        int $limit = 50,
        int $offset = 0
    ): array {
        $sql = 'SELECT n.id, n.user_id, n.group_id, n.notification_type, n.title, n.message,
                       n.related_entity_type, n.related_entity_id, n.is_read, n.read_at, n.created_at,
                       g.name AS group_name
                FROM notifications n
                INNER JOIN `groups` g ON g.id = n.group_id
                WHERE n.user_id = :user_id';

        if ($unreadOnly) {
            $sql .= ' AND n.is_read = 0';
        }

        $sql .= ' ORDER BY n.created_at DESC, n.id DESC LIMIT :limit OFFSET :offset';

        $stmt = $this->db()->prepare($sql);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function findByIdForUser(int $id, int $userId): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT n.id, n.user_id, n.group_id, n.notification_type, n.title, n.message,
                    n.related_entity_type, n.related_entity_id, n.is_read, n.read_at, n.created_at
             FROM notifications n
             WHERE n.id = :id AND n.user_id = :user_id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function markRead(int $id, int $userId): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE notifications
             SET is_read = 1,
                 read_at = COALESCE(read_at, CURRENT_TIMESTAMP)
             WHERE id = :id AND user_id = :user_id'
        );
        $stmt->execute(['id' => $id, 'user_id' => $userId]);

        return $stmt->rowCount() > 0;
    }

    public function markAllRead(int $userId, ?int $groupId = null): int
    {
        $sql = 'UPDATE notifications
                SET is_read = 1,
                    read_at = COALESCE(read_at, CURRENT_TIMESTAMP)
                WHERE user_id = :user_id AND is_read = 0';
        $params = ['user_id' => $userId];

        if ($groupId !== null) {
            $sql .= ' AND group_id = :group_id';
            $params['group_id'] = $groupId;
        }

        $stmt = $this->db()->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount();
    }
}
