<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Helpers\JsonResponse;
use App\Services\IndividualExpenseService;

/**
 * Handles admin-only individual member expenses, fines, penalties, and extra bills.
 */
final class IndividualExpenseController extends BaseController
{
    private IndividualExpenseService $individualExpenses;

    public function __construct(?IndividualExpenseService $individualExpenses = null)
    {
        $this->individualExpenses = $individualExpenses ?? new IndividualExpenseService();
    }

    public function apiList(Request $request, string $id): void
    {
        $groupId = $this->parseId($id, 'This group could not be found.');
        $userRaw = trim((string) $request->query('user_id', ''));
        $filterUserId = ($userRaw !== '' && ctype_digit($userRaw) && (int) $userRaw > 0) ? (int) $userRaw : null;

        $periodRaw = trim((string) $request->query('period_id', ''));
        $periodId = ($periodRaw !== '' && ctype_digit($periodRaw) && (int) $periodRaw > 0) ? (int) $periodRaw : null;

        $includeReversed = in_array(strtolower((string) $request->query('include_reversed', '0')), ['1', 'true'], true);
        $data = $this->individualExpenses->forGroup($groupId, $this->userId(), $filterUserId, $periodId, $includeReversed);

        JsonResponse::success($data);
    }

    public function store(Request $request, string $id): void
    {
        $groupId = $this->parseId($id, 'This group could not be found.');
        $input = $request->all();
        $result = $this->individualExpenses->create($groupId, $this->userId(), $input);

        $this->respond(
            $request,
            $result,
            "/groups/{$groupId}",
            "/groups/{$groupId}",
            ['individual_expense_id' => $result['individual_expense_id'] ?? null],
            $input
        );
    }

    public function update(Request $request, string $id, string $itemId): void
    {
        $groupId = $this->parseId($id, 'This group could not be found.');
        $resolvedItemId = $this->parseId($itemId, 'Individual charge not found.');
        $input = $request->all();
        $result = $this->individualExpenses->update($groupId, $resolvedItemId, $this->userId(), $input);

        $this->respond($request, $result, "/groups/{$groupId}", "/groups/{$groupId}", [], $input);
    }

    public function reverse(Request $request, string $id, string $itemId): void
    {
        $groupId = $this->parseId($id, 'This group could not be found.');
        $resolvedItemId = $this->parseId($itemId, 'Individual charge not found.');
        $reason = (string) $request->input('reason', '');
        $result = $this->individualExpenses->reverse($groupId, $resolvedItemId, $this->userId(), $reason);

        $this->respond($request, $result, "/groups/{$groupId}", "/groups/{$groupId}");
    }

    private function userId(): int
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw new HttpException(401);
        }

        return $userId;
    }

    private function parseId(string $value, string $notFoundMessage): int
    {
        if (!ctype_digit($value) || (int) $value < 1) {
            throw new HttpException(404, $notFoundMessage);
        }

        return (int) $value;
    }
}
