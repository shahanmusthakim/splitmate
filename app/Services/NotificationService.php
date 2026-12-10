<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use App\Helpers\Money;
use App\Models\AuditLog;
use App\Models\GroupMember;
use App\Models\Notification;

/**
 * In-app notification orchestration and strict user-scoped inbox access.
 *
 * Financial write services call the notify* helpers inside the same database
 * transaction as the underlying mutation so alerts stay consistent with data.
 */
final class NotificationService
{
    private Notification $notifications;
    private GroupMember $members;

    public function __construct(?Notification $notifications = null, ?GroupMember $members = null)
    {
        $this->notifications = $notifications ?? new Notification();
        $this->members = $members ?? new GroupMember();
    }

    public function notifyDepositChanged(
        int $groupId,
        string $groupName,
        string $currency,
        int $targetUserId,
        int $depositId,
        string $action,
        int $amountCents,
        string $depositDate
    ): int {
        $formatted = Money::format($amountCents, $currency);

        [$type, $title, $message] = match ($action) {
            'updated' => [
                Notification::TYPE_DEPOSIT_UPDATED,
                'Deposit updated in ' . $groupName,
                sprintf('Your deposit record on %s was updated to %s.', $depositDate, $formatted),
            ],
            'reversed' => [
                Notification::TYPE_DEPOSIT_REVERSED,
                'Deposit reversed in ' . $groupName,
                sprintf('Your %s deposit on %s was reversed by an admin.', $formatted, $depositDate),
            ],
            default => [
                Notification::TYPE_DEPOSIT_CREATED,
                'Deposit recorded in ' . $groupName,
                sprintf('An admin recorded a deposit of %s for your account on %s.', $formatted, $depositDate),
            ],
        };

        return $this->notifications->create(
            $targetUserId,
            $groupId,
            $type,
            $this->truncate($title, 140),
            $this->truncate($message, 500),
            AuditLog::ENTITY_DEPOSIT,
            $depositId
        );
    }

    public function notifyIndividualExpenseChanged(
        int $groupId,
        string $groupName,
        string $currency,
        int $targetUserId,
        int $individualExpenseId,
        string $action,
        string $expenseType,
        int $amountCents,
        string $description,
        string $expenseDate
    ): int {
        $formatted = Money::format($amountCents, $currency);
        $typeLabel = ucfirst(str_replace('_', ' ', $expenseType));

        [$type, $title, $message] = match ($action) {
            'updated' => [
                Notification::TYPE_INDIVIDUAL_EXPENSE_UPDATED,
                "{$typeLabel} updated in {$groupName}",
                sprintf('Your individual charge "%s" on %s was updated to %s.', $description, $expenseDate, $formatted),
            ],
            'reversed' => [
                Notification::TYPE_INDIVIDUAL_EXPENSE_REVERSED,
                "{$typeLabel} reversed in {$groupName}",
                sprintf('Your %s charge "%s" (%s) was reversed.', $typeLabel, $description, $formatted),
            ],
            default => [
                Notification::TYPE_INDIVIDUAL_EXPENSE_CREATED,
                "New {$typeLabel} in {$groupName}",
                sprintf('An admin added an individual %s of %s (%s) on %s.', strtolower($typeLabel), $formatted, $description, $expenseDate),
            ],
        };

        return $this->notifications->create(
            $targetUserId,
            $groupId,
            $type,
            $this->truncate($title, 140),
            $this->truncate($message, 500),
            AuditLog::ENTITY_INDIVIDUAL_EXPENSE,
            $individualExpenseId
        );
    }

    public function notifyGroupExpenseChanged(
        int $groupId,
        string $groupName,
        string $currency,
        int $expenseId,
        string $action,
        int $amountCents,
        string $description,
        string $expenseDate,
        int $actorUserId,
        bool $excludeActor = true
    ): int {
        $formatted = Money::format($amountCents, $currency);

        [$type, $title, $message] = match ($action) {
            'updated' => [
                Notification::TYPE_GROUP_EXPENSE_UPDATED,
                'Group expense updated in ' . $groupName,
                sprintf('Group expense "%s" on %s was updated to %s.', $description, $expenseDate, $formatted),
            ],
            'reversed' => [
                Notification::TYPE_GROUP_EXPENSE_REVERSED,
                'Group expense reversed in ' . $groupName,
                sprintf('Group expense "%s" (%s on %s) was reversed.', $description, $formatted, $expenseDate),
            ],
            default => [
                Notification::TYPE_GROUP_EXPENSE_CREATED,
                'New group expense in ' . $groupName,
                sprintf('An admin recorded "%s" for %s on %s.', $description, $formatted, $expenseDate),
            ],
        };

        $recipients = $this->recipientIds($groupId, $actorUserId, $excludeActor);

        return $this->notifications->createForUsers(
            $recipients,
            $groupId,
            $type,
            $this->truncate($title, 140),
            $this->truncate($message, 500),
            AuditLog::ENTITY_GROUP_EXPENSE,
            $expenseId
        );
    }

    public function notifyMonthlyReportPublished(
        int $groupId,
        string $groupName,
        int $periodId,
        string $periodLabel,
        int $actorUserId,
        bool $excludeActor = true
    ): int {
        $recipients = $this->recipientIds($groupId, $actorUserId, $excludeActor);

        return $this->notifications->createForUsers(
            $recipients,
            $groupId,
            Notification::TYPE_MONTHLY_REPORT_PUBLISHED,
            $this->truncate("Monthly report published: {$periodLabel}", 140),
            $this->truncate("The {$periodLabel} financial summary for {$groupName} is now published.", 500),
            AuditLog::ENTITY_PERIOD,
            $periodId
        );
    }

    public function notifyGroupLifecycleChanged(
        int $groupId,
        string $groupName,
        string $action,
        int $actorUserId,
        bool $excludeActor = true
    ): int {
        [$type, $title, $message] = $action === 'reopened'
            ? [
                Notification::TYPE_GROUP_REOPENED,
                'Group reopened: ' . $groupName,
                "An admin reopened {$groupName} for new financial activity.",
            ]
            : [
                Notification::TYPE_GROUP_CLOSED,
                'Group closed: ' . $groupName,
                "An admin closed {$groupName}. Financial records are now read-only.",
            ];

        $recipients = $this->recipientIds($groupId, $actorUserId, $excludeActor);

        return $this->notifications->createForUsers(
            $recipients,
            $groupId,
            $type,
            $this->truncate($title, 140),
            $this->truncate($message, 500),
            AuditLog::ENTITY_GROUP,
            $groupId
        );
    }

    /**
     * Load the authenticated user's notifications and current unread count.
     *
     * @return array{items: array<int, array<string, mixed>>, unread_count: int}
     */
    public function listForUser(int $userId, bool $unreadOnly = false, int $limit = 30, int $offset = 0): array
    {
        return [
            'items'        => $this->notifications->listForUser($userId, $unreadOnly, $limit, $offset),
            'unread_count' => $this->notifications->unreadCountForUser($userId),
        ];
    }

    public function unreadCount(int $userId): int
    {
        return $this->notifications->unreadCountForUser($userId);
    }

    /** @return array{notification: array<string, mixed>, unread_count: int} */
    public function markRead(int $notificationId, int $userId): array
    {
        if ($notificationId <= 0) {
            throw new HttpException(404, 'Notification not found.');
        }

        $row = $this->notifications->findByIdForUser($notificationId, $userId);
        if ($row === null) {
            throw new HttpException(404, 'Notification not found.');
        }

        $this->notifications->markRead($notificationId, $userId);
        $updated = $this->notifications->findByIdForUser($notificationId, $userId) ?? $row;

        return [
            'notification' => $updated,
            'unread_count' => $this->notifications->unreadCountForUser($userId),
        ];
    }

    /** @return array{marked_count: int, unread_count: int} */
    public function markAllRead(int $userId, ?int $groupId = null): array
    {
        $markedCount = $this->notifications->markAllRead($userId, $groupId);

        return [
            'marked_count' => $markedCount,
            'unread_count' => $this->notifications->unreadCountForUser($userId),
        ];
    }

    /** @return int[] */
    private function recipientIds(int $groupId, int $actorUserId, bool $excludeActor): array
    {
        $ids = [];
        foreach ($this->members->activeMembers($groupId) as $member) {
            $uid = (int) $member['user_id'];
            if ($excludeActor && $uid === $actorUserId) {
                continue;
            }
            $ids[] = $uid;
        }

        return $ids;
    }

    private function truncate(string $text, int $maxLength): string
    {
        if (mb_strlen($text, 'UTF-8') <= $maxLength) {
            return $text;
        }

        return mb_substr($text, 0, $maxLength - 1, 'UTF-8') . "\u{2026}";
    }
}
