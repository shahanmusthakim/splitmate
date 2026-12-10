<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Data-access model for `audit_logs` (immutable audit trail with JSON snapshots).
 */
final class AuditLog
{
    public const ENTITY_DEPOSIT = 'deposit';
    public const ENTITY_GROUP_EXPENSE = 'group_expense';
    public const ENTITY_INDIVIDUAL_EXPENSE = 'individual_expense';
    public const ENTITY_GROUP = 'group';
    public const ENTITY_PERIOD = 'financial_period';
    public const ENTITY_MEMBER = 'member';

    public const ACTION_CREATE = 'create';
    public const ACTION_UPDATE = 'update';
    public const ACTION_REVERSE = 'reverse';
    public const ACTION_CLOSE = 'close';
    public const ACTION_REOPEN = 'reopen';
    public const ACTION_PUBLISH_REPORT = 'publish_report';
    public const ACTION_ADD_MEMBER = 'add_member';
    public const ACTION_REMOVE_MEMBER = 'remove_member';
    public const ACTION_CHANGE_ROLE = 'change_role';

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
     * @param array<string, mixed>|null $beforeState
     * @param array<string, mixed>|null $afterState
     */
    public function record(
        int $groupId,
        int $actorUserId,
        string $entityType,
        int $entityId,
        string $action,
        ?int $targetUserId = null,
        ?array $beforeState = null,
        ?array $afterState = null,
        ?string $reason = null
    ): int {
        $stmt = $this->db()->prepare(
            'INSERT INTO audit_logs
                (group_id, actor_user_id, entity_type, entity_id, action, target_user_id, before_state, after_state, reason)
             VALUES
                (:group_id, :actor_user_id, :entity_type, :entity_id, :action, :target_user_id, :before_state, :after_state, :reason)'
        );
        $stmt->execute([
            'group_id'       => $groupId,
            'actor_user_id'  => $actorUserId,
            'entity_type'    => $entityType,
            'entity_id'      => $entityId,
            'action'         => $action,
            'target_user_id' => $targetUserId,
            'before_state'   => $beforeState !== null
                ? json_encode($beforeState, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null,
            'after_state'    => $afterState !== null
                ? json_encode($afterState, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null,
            'reason'         => $reason,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /** @return array<int, array<string, mixed>> */
    public function listForGroup(int $groupId, ?string $entityType = null, int $limit = 100): array
    {
        $where = ['a.group_id = :group_id'];
        $params = ['group_id' => $groupId];

        if ($entityType !== null && $entityType !== '') {
            $where[] = 'a.entity_type = :entity_type';
            $params['entity_type'] = $entityType;
        }

        $whereSql = implode(' AND ', $where);
        $stmt = $this->db()->prepare(
            "SELECT a.id, a.group_id, a.actor_user_id, a.entity_type, a.entity_id, a.action,
                    a.target_user_id, a.before_state, a.after_state, a.reason, a.created_at,
                    actor.full_name AS actor_name,
                    target.full_name AS target_user_name
             FROM audit_logs a
             INNER JOIN users actor ON actor.id = a.actor_user_id
             LEFT JOIN users target ON target.id = a.target_user_id
             WHERE {$whereSql}
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT :limit"
        );

        $stmt->bindValue(':group_id', $groupId, PDO::PARAM_INT);
        if (isset($params['entity_type'])) {
            $stmt->bindValue(':entity_type', $params['entity_type'], PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function listForEntity(string $entityType, int $entityId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT a.id, a.group_id, a.actor_user_id, a.entity_type, a.entity_id, a.action,
                    a.target_user_id, a.before_state, a.after_state, a.reason, a.created_at,
                    actor.full_name AS actor_name,
                    target.full_name AS target_user_name
             FROM audit_logs a
             INNER JOIN users actor ON actor.id = a.actor_user_id
             LEFT JOIN users target ON target.id = a.target_user_id
             WHERE a.entity_type = :entity_type AND a.entity_id = :entity_id
             ORDER BY a.created_at DESC, a.id DESC'
        );
        $stmt->execute([
            'entity_type' => $entityType,
            'entity_id'   => $entityId,
        ]);

        return $stmt->fetchAll();
    }
}
