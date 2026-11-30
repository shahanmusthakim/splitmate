<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\View;
use App\Helpers\JsonResponse;
use App\Services\DashboardService;

/**
 * Serves the authenticated dashboard page and its async JSON analytics endpoint.
 */
final class DashboardController extends BaseController
{
    private const SCRIPTS = ['js/dashboard.js'];

    private DashboardService $dashboard;

    public function __construct(?DashboardService $dashboard = null)
    {
        $this->dashboard = $dashboard ?? new DashboardService();
    }

    public function index(Request $request): void
    {
        $user = Auth::user();
        if ($user === null) {
            throw new HttpException(401);
        }

        View::render('dashboard/index', [
            'title'           => 'Dashboard',
            'user'            => $user,
            'externalScripts' => ['https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js'],
            'scripts'         => self::SCRIPTS,
        ]);
    }

    public function apiSummary(Request $request): void
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw new HttpException(401);
        }

        $monthsParam = (string) $request->query('months', '6');
        $months = $monthsParam === '12' ? 12 : 6;

        $summary = $this->dashboard->summary($userId, $months);

        JsonResponse::success($summary);
    }
}
