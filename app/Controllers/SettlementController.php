<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Helpers\JsonResponse;
use App\Services\BalanceService;
use App\Services\GroupService;
use App\Services\SettlementService;

/**
 * Handles recording settlements and viewing settlement history & live balances.
 */
final class SettlementController extends BaseController
{
    private SettlementService $settlements;
    private BalanceService $balances;
    private GroupService $groups;

    public function __construct(
        ?SettlementService $settlements = null,
        ?BalanceService $balances = null,
        ?GroupService $groups = null
    ) {
        $this->groups = $groups ?? new GroupService();
        $this->balances = $balances ?? new BalanceService(null, $this->groups);
        $this->settlements = $settlements ?? new SettlementService(null, null, null, $this->groups, $this->balances);
    }

    public function index(Request $request): void
    {
        $userId = $this->userId();
        $groupIdRaw = (string) $request->query('group_id', '');
        $groupId = ctype_digit($groupIdRaw) && (int) $groupIdRaw > 0 ? (int) $groupIdRaw : null;
        $direction = (string) $request->query('direction', 'all');
        if (!in_array($direction, ['all', 'paid', 'received'], true)) {
            $direction = 'all';
        }

        View::render('settlements/index', [
            'title'         => 'Settlement History',
            'groups'        => $this->groups->listForUser($userId),
            'settlements'   => $this->settlements->listForUser($userId, $groupId, $direction),
            'currentUserId' => $userId,
            'filters'       => [
                'group_id'  => $groupId,
                'direction' => $direction,
            ],
        ]);
    }

    public function store(Request $request, string $id): void
    {
        $groupId = $this->parseId($id);
        $input = $request->all();
        $token = isset($input['submission_token']) && is_string($input['submission_token'])
            ? $input['submission_token']
            : null;

        $result = $this->settlements->record($groupId, $this->userId(), $input, $token);

        if ($request->wantsJson() && $result['success']) {
            Session::flash('success', $result['message']);
        }

        $this->respond(
            $request,
            $result,
            "/groups/{$groupId}",
            "/groups/{$groupId}",
            [
                'settlement_id'   => $result['settlement_id'] ?? null,
                'remaining_cents' => $result['remaining_cents'] ?? null,
                'redirect'        => Url::to("/groups/{$groupId}"),
            ],
            $input
        );
    }

    public function apiBalances(Request $request, string $id): void
    {
        $groupId = $this->parseId($id);
        $summary = $this->balances->groupSummary($groupId, $this->userId());

        JsonResponse::success($summary);
    }

    private function userId(): int
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw new HttpException(401);
        }

        return $userId;
    }

    private function parseId(string $value): int
    {
        if (!ctype_digit($value) || (int) $value < 1) {
            throw new HttpException(404, 'This group could not be found.');
        }

        return (int) $value;
    }
}
