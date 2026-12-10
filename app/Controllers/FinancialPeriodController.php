<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Helpers\JsonResponse;
use App\Services\FinancialPeriodService;

/**
 * Group financial period cycles and monthly report endpoints.
 */
final class FinancialPeriodController extends BaseController
{
    private FinancialPeriodService $periods;

    public function __construct(?FinancialPeriodService $periods = null)
    {
        $this->periods = $periods ?? new FinancialPeriodService();
    }

    public function apiIndex(Request $request, string $id): void
    {
        $groupId = $this->parseId($id);
        $items = $this->periods->listSummariesForGroup($groupId, $this->userId());

        JsonResponse::success(['periods' => $items]);
    }

    public function show(Request $request, string $id, string $periodId): void
    {
        $groupId = $this->parseId($id);
        $resolvedPeriodId = $this->parseId($periodId, 'Financial period not found.');
        $report = $this->periods->report($groupId, $this->userId(), $resolvedPeriodId);

        View::render('groups/period-report', [
            'title'  => $report['period']['label'] . ' Report · ' . $report['group']['name'],
            'report' => $report,
        ]);
    }

    public function store(Request $request, string $id): void
    {
        $groupId = $this->parseId($id);
        $periodKey = (string) $request->input('period_key', '');
        $result = $this->periods->createPeriod($groupId, $this->userId(), $periodKey);

        $this->respond(
            $request,
            $result,
            "/groups/{$groupId}",
            "/groups/{$groupId}",
            ['period' => $result['period'] ?? null],
            ['period_key' => $periodKey]
        );
    }

    public function publish(Request $request, string $id, string $periodId): void
    {
        $groupId = $this->parseId($id);
        $resolvedPeriodId = $this->parseId($periodId, 'Financial period not found.');
        $result = $this->periods->publishReport($groupId, $this->userId(), $resolvedPeriodId);

        $this->respond(
            $request,
            $result,
            "/groups/{$groupId}/periods/{$resolvedPeriodId}",
            "/groups/{$groupId}/periods/{$resolvedPeriodId}"
        );
    }

    public function close(Request $request, string $id, string $periodId): void
    {
        $groupId = $this->parseId($id);
        $resolvedPeriodId = $this->parseId($periodId, 'Financial period not found.');
        $result = $this->periods->closePeriod($groupId, $this->userId(), $resolvedPeriodId);

        $this->respond(
            $request,
            $result,
            "/groups/{$groupId}/periods/{$resolvedPeriodId}",
            "/groups/{$groupId}/periods/{$resolvedPeriodId}"
        );
    }

    public function reopen(Request $request, string $id, string $periodId): void
    {
        $groupId = $this->parseId($id);
        $resolvedPeriodId = $this->parseId($periodId, 'Financial period not found.');
        $result = $this->periods->reopenPeriod($groupId, $this->userId(), $resolvedPeriodId);

        $this->respond(
            $request,
            $result,
            "/groups/{$groupId}/periods/{$resolvedPeriodId}",
            "/groups/{$groupId}/periods/{$resolvedPeriodId}"
        );
    }

    private function userId(): int
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw new HttpException(401);
        }

        return $userId;
    }

    private function parseId(string $value, string $notFoundMessage = 'This group could not be found.'): int
    {
        if (!ctype_digit($value) || (int) $value < 1) {
            throw new HttpException(404, $notFoundMessage);
        }

        return (int) $value;
    }
}
