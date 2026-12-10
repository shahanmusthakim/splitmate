<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Url;
use App\Core\View;
use App\Helpers\JsonResponse;
use App\Services\NotificationService;

/**
 * Handles in-app notifications inbox page and asynchronous Fetch JSON endpoints.
 */
final class NotificationController extends BaseController
{
    private NotificationService $notifications;

    public function __construct(?NotificationService $notifications = null)
    {
        $this->notifications = $notifications ?? new NotificationService();
    }

    public function index(Request $request): void
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw new HttpException(401);
        }

        $filter = (string) $request->query('filter', 'all');
        $unreadOnly = $filter === 'unread';
        $data = $this->notifications->listForUser($userId, $unreadOnly, 50, 0);

        View::render('notifications/index', [
            'title'         => 'Notifications',
            'items'         => $data['items'],
            'unreadCount'   => $data['unread_count'],
            'unreadOnly'    => $unreadOnly,
        ]);
    }

    public function apiIndex(Request $request): void
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw new HttpException(401);
        }

        $unreadParam = (string) $request->query('unread', '0');
        $unreadOnly = in_array(strtolower($unreadParam), ['1', 'true', 'yes'], true);

        $rawLimit = (string) $request->query('limit', '20');
        $limit = ctype_digit($rawLimit) ? max(1, min(50, (int) $rawLimit)) : 20;

        $rawOffset = (string) $request->query('offset', '0');
        $offset = ctype_digit($rawOffset) ? max(0, (int) $rawOffset) : 0;

        $data = $this->notifications->listForUser($userId, $unreadOnly, $limit, $offset);
        $items = array_map(static function (array $row): array {
            $id = (int) $row['id'];
            $groupId = (int) $row['group_id'];
            $createdAt = (string) ($row['created_at'] ?? '');

            return [
                'id'                  => $id,
                'group_id'            => $groupId,
                'group_name'          => (string) ($row['group_name'] ?? ''),
                'notification_type'   => (string) ($row['notification_type'] ?? ''),
                'title'               => (string) ($row['title'] ?? ''),
                'message'             => (string) ($row['message'] ?? ''),
                'related_entity_type' => $row['related_entity_type'],
                'related_entity_id'   => $row['related_entity_id'] !== null ? (int) $row['related_entity_id'] : null,
                'is_read'             => (int) ($row['is_read'] ?? 0) === 1,
                'read_at'             => $row['read_at'],
                'created_at'          => $createdAt,
                'created_label'       => $createdAt !== '' ? date('M j, Y g:i A', strtotime($createdAt)) : '',
                'group_url'           => Url::to('/groups/' . $groupId),
                'mark_read_url'       => Url::to('/api/notifications/' . $id . '/read'),
            ];
        }, $data['items']);

        JsonResponse::success([
            'items'        => $items,
            'unread_count' => $data['unread_count'],
        ]);
    }

    public function markRead(Request $request, string $id): void
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw new HttpException(401);
        }

        $notificationId = ctype_digit($id) ? (int) $id : 0;
        $result = $this->notifications->markRead($notificationId, $userId);

        $redirectTo = $request->query('filter') === 'unread' ? '/notifications?filter=unread' : '/notifications';
        $this->respond(
            $request,
            ['success' => true, 'message' => 'Notification marked as read.'],
            $redirectTo,
            $redirectTo,
            $result
        );
    }

    public function markAllRead(Request $request): void
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw new HttpException(401);
        }

        $rawGroupId = trim((string) $request->input('group_id', ''));
        $groupId = ($rawGroupId !== '' && ctype_digit($rawGroupId)) ? (int) $rawGroupId : null;
        $result = $this->notifications->markAllRead($userId, $groupId);

        $this->respond(
            $request,
            ['success' => true, 'message' => 'All notifications marked as read.'],
            '/notifications',
            '/notifications',
            $result
        );
    }
}
