<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;

/**
 * Business service for writing and querying immutable financial & membership audit logs.
 */
final class AuditService
{
    private AuditLog $logs;
    private GroupService $groupService;

    public function __construct(?AuditLog $logs = null, ?GroupService $groupService = null)
    {
        $this->logs = $logs ?? new AuditLog();
        $this->groupService = $groupService ?? new GroupService();
    }

    /** @param array<string, mixed> $afterState */
    public function recordCreate(
        int $groupId,
        int $actorUserId,
        string $entityType,
        int $entityId,
        array $afterState,
        ?int $targetUserId = null,
        ?string $reason = null
    ): int {
        return $this->logs->record(
            $groupId,
            $actorUserId,
            $entityType,
            $entityId,
            AuditLog::ACTION_CREATE,
            $targetUserId,
            null,
            $afterState,
            $reason
        );
    }

    /**
     * @param array<string, mixed> $beforeState
     * @param array<string, mixed> $afterState
     */
    public function recordUpdate(
        int $groupId,
        int $actorUserId,
        string $entityType,
        int $entityId,
        array $beforeState,
        array $afterState,
        ?int $targetUserId = null,
        ?string $reason = null
    ): int {
        return $this->logs->record(
            $groupId,
            $actorUserId,
            $entityType,
            $entityId,
            AuditLog::ACTION_UPDATE,
            $targetUserId,
            $beforeState,
            $afterState,
            $reason
        );
    }

    /**
     * @param array<string, mixed> $beforeState
     * @param array<string, mixed> $afterState
     */
    public function recordReverse(
        int $groupId,
        int $actorUserId,
        string $entityType,
        int $entityId,
        array $beforeState,
        array $afterState,
        ?int $targetUserId = null,
        ?string $reason = null
    ): int {
        return $this->logs->record(
            $groupId,
            $actorUserId,
            $entityType,
            $entityId,
            AuditLog::ACTION_REVERSE,
            $targetUserId,
            $beforeState,
            $afterState,
            $reason
        );
    }

    /**
     * @param array<string, mixed>|null $beforeState
     * @param array<string, mixed>|null $afterState
     */
    public function recordLifecycle(
        int $groupId,
        int $actorUserId,
        string $entityType,
        int $entityId,
        string $action,
        ?array $beforeState = null,
        ?array $afterState = null,
        ?int $targetUserId = null,
        ?string $reason = null
    ): int {
        return $this->logs->record(
            $groupId,
            $actorUserId,
            $entityType,
            $entityId,
            $action,
            $targetUserId,
            $beforeState,
            $afterState,
            $reason
        );
    }

    /**
     * Authorized group audit trail (active members and admins only).
     *
     * Privacy rule: individual_expense audit entries belonging to other members
     * are filtered out when viewed by a non-admin member.
     *
     * @return array<int, array<string, mixed>>
     */
    public function groupFeed(int $groupId, int $actorUserId, ?string $entityType = null, int $limit = 100): array
    {
        $context = $this->groupService->requireMember($groupId, $actorUserId);
        $isAdmin = ($context['membership']['role'] ?? 'member') === \App\Models\GroupMember::ROLE_ADMIN;

        $rows = $this->logs->listForGroup($groupId, $entityType, $limit);
        if ($isAdmin) {
            return $rows;
        }

        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => ($row['entity_type'] ?? '') !== AuditLog::ENTITY_INDIVIDUAL_EXPENSE
                || (int) ($row['target_user_id'] ?? 0) === $actorUserId
        ));
    }
}
