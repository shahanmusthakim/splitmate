<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Helpers\JsonResponse;
use App\Services\AuditService;

/**
 * Exposes group audit trail feed for active members and admins via Fetch API.
 */
final class AuditController extends BaseController
{
    private AuditService $audit;

    public function __construct(?AuditService $audit = null)
    {
        $this->audit = $audit ?? new AuditService();
    }

    public function apiIndex(Request $request, string $id): void
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw new HttpException(401);
        }

        if (!ctype_digit($id) || (int) $id < 1) {
            throw new HttpException(404, 'This group could not be found.');
        }

        $entityType = trim((string) $request->query('entity_type', ''));
        $rawLimit = trim((string) $request->query('limit', '50'));
        $limit = ctype_digit($rawLimit) ? max(1, min(100, (int) $rawLimit)) : 50;

        $items = $this->audit->groupFeed((int) $id, $userId, $entityType !== '' ? $entityType : null, $limit);

        JsonResponse::success(['logs' => $items]);
    }
}
