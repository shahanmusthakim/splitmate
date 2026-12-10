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
     * @return array<int, array<string, mixed>>
     */
    public function groupFeed(int $groupId, int $actorUserId, ?string $entityType = null, int $limit = 100): array
    {
        $this->groupService->requireMember($groupId, $actorUserId);

        return $this->logs->listForGroup($groupId, $entityType, $limit);
    }
}
