<?php

declare(strict_types=1);

use App\Controllers\AuditController;
use App\Controllers\DashboardController;
use App\Controllers\ExpenseController;
use App\Controllers\FinancialPeriodController;
use App\Controllers\HomeController;
use App\Controllers\IndividualExpenseController;
use App\Controllers\NotificationController;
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
    $router->get('/api/groups/{id}/dashboard', [DashboardController::class, 'apiGroupDashboard'], [AuthMiddleware::class]);
    $router->get('/api/groups/{id}/audit-logs', [AuditController::class, 'apiIndex'], [AuthMiddleware::class]);
    $router->get('/api/groups/{id}/expenses', [ExpenseController::class, 'apiList'], [AuthMiddleware::class]);
    $router->get('/api/groups/{id}/eligible-members', [ExpenseController::class, 'apiEligibleMembers'], [AuthMiddleware::class]);
    $router->get('/api/groups/{id}/individual-expenses', [IndividualExpenseController::class, 'apiList'], [AuthMiddleware::class]);
    $router->get('/api/groups/{id}/balances', [SettlementController::class, 'apiBalances'], [AuthMiddleware::class]);
    $router->get('/api/groups/{id}/periods', [FinancialPeriodController::class, 'apiIndex'], [AuthMiddleware::class]);

    // Notifications JSON API
    $router->get('/api/notifications', [NotificationController::class, 'apiIndex'], [AuthMiddleware::class]);
    $router->post('/api/notifications/read-all', [NotificationController::class, 'markAllRead'], [AuthMiddleware::class]);
    $router->post('/api/notifications/{id}/read', [NotificationController::class, 'markRead'], [AuthMiddleware::class]);
};
