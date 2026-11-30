<?php

declare(strict_types=1);

use App\Controllers\DashboardController;
use App\Controllers\ExpenseController;
use App\Controllers\HomeController;
use App\Controllers\SettlementController;
use App\Core\Router;
use App\Middleware\AuthMiddleware;

/*
 * JSON API routes for Fetch requests.
 * Export endpoints will be added in Phase 9B.
 */
return static function (Router $router): void {
    $router->get('/api/health', [HomeController::class, 'health']);
    $router->get('/api/dashboard', [DashboardController::class, 'apiSummary'], [AuthMiddleware::class]);
    $router->get('/api/groups/{id}/expenses', [ExpenseController::class, 'apiList'], [AuthMiddleware::class]);
    $router->get('/api/groups/{id}/balances', [SettlementController::class, 'apiBalances'], [AuthMiddleware::class]);
};
