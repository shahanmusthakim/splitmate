<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\DepositController;
use App\Controllers\ExpenseController;
use App\Controllers\ExportController;
use App\Controllers\FinancialPeriodController;
use App\Controllers\GoogleAuthController;
use App\Controllers\GroupController;
use App\Controllers\HomeController;
use App\Controllers\IndividualExpenseController;
use App\Controllers\NotificationController;
use App\Controllers\ProfileController;
use App\Core\Router;
use App\Middleware\AuthMiddleware;
use App\Middleware\GuestMiddleware;

/*
 * Web page routes.
 */
return static function (Router $router): void {
    $router->get('/', [HomeController::class, 'index']);

    // Guest-only authentication routes
    $router->get('/signup', [AuthController::class, 'showSignup'], [GuestMiddleware::class]);
    $router->post('/signup', [AuthController::class, 'signup'], [GuestMiddleware::class]);
    $router->get('/login', [AuthController::class, 'showLogin'], [GuestMiddleware::class]);
    $router->post('/login', [AuthController::class, 'login'], [GuestMiddleware::class]);
    $router->get('/auth/google', [GoogleAuthController::class, 'redirectToGoogle'], [GuestMiddleware::class]);
    $router->get('/auth/google/callback', [GoogleAuthController::class, 'callback']);

    // Authenticated routes
    $router->post('/logout', [AuthController::class, 'logout'], [AuthMiddleware::class]);
    $router->get('/dashboard', [DashboardController::class, 'index'], [AuthMiddleware::class]);
    $router->get('/profile', [ProfileController::class, 'show'], [AuthMiddleware::class]);
    $router->post('/profile', [ProfileController::class, 'update'], [AuthMiddleware::class]);
    $router->post('/profile/password', [ProfileController::class, 'updatePassword'], [AuthMiddleware::class]);
    $router->post('/profile/google/connect', [GoogleAuthController::class, 'connect'], [AuthMiddleware::class]);
    $router->post('/profile/google/disconnect', [GoogleAuthController::class, 'disconnect'], [AuthMiddleware::class]);

    // In-app Notifications inbox
    $router->get('/notifications', [NotificationController::class, 'index'], [AuthMiddleware::class]);
    $router->post('/notifications/read-all', [NotificationController::class, 'markAllRead'], [AuthMiddleware::class]);
    $router->post('/notifications/{id}/read', [NotificationController::class, 'markRead'], [AuthMiddleware::class]);

    // Groups (authenticated). "/groups/create" must be registered before "/groups/{id}".
    $auth = [AuthMiddleware::class];
    $router->get('/groups', [GroupController::class, 'index'], $auth);
    $router->get('/groups/create', [GroupController::class, 'create'], $auth);
    $router->post('/groups', [GroupController::class, 'store'], $auth);
    $router->get('/groups/{id}', [GroupController::class, 'show'], $auth);
    $router->get('/groups/{id}/edit', [GroupController::class, 'edit'], $auth);
    $router->post('/groups/{id}', [GroupController::class, 'update'], $auth);
    $router->post('/groups/{id}/delete', [GroupController::class, 'destroy'], $auth);
    $router->post('/groups/{id}/close', [GroupController::class, 'close'], $auth);
    $router->post('/groups/{id}/reopen', [GroupController::class, 'reopen'], $auth);
    $router->post('/groups/{id}/leave', [GroupController::class, 'leave'], $auth);
    $router->post('/groups/{id}/members', [GroupController::class, 'addMember'], $auth);
    $router->post('/groups/{id}/members/{userId}/remove', [GroupController::class, 'removeMember'], $auth);
    $router->post('/groups/{id}/members/{userId}/role', [GroupController::class, 'changeRole'], $auth);

    // Financial Periods & Monthly Reports
    $router->post('/groups/{id}/periods', [FinancialPeriodController::class, 'store'], $auth);
    $router->get('/groups/{id}/periods/{periodId}', [FinancialPeriodController::class, 'show'], $auth);
    $router->post('/groups/{id}/periods/{periodId}/publish', [FinancialPeriodController::class, 'publish'], $auth);
    $router->post('/groups/{id}/periods/{periodId}/close', [FinancialPeriodController::class, 'close'], $auth);
    $router->post('/groups/{id}/periods/{periodId}/reopen', [FinancialPeriodController::class, 'reopen'], $auth);

    // Group Deposits (authenticated; admin-only enforced in DepositService)
    $router->post('/groups/{id}/deposits', [DepositController::class, 'store'], $auth);
    $router->post('/groups/{id}/deposits/{depositId}', [DepositController::class, 'update'], $auth);
    $router->post('/groups/{id}/deposits/{depositId}/reverse', [DepositController::class, 'reverse'], $auth);
    $router->post('/groups/{id}/deposits/{depositId}/delete', [DepositController::class, 'destroy'], $auth);

    // Individual Expenses, Fines & Extra Bills (authenticated; admin-only enforced in IndividualExpenseService)
    $router->post('/groups/{id}/individual-expenses', [IndividualExpenseController::class, 'store'], $auth);
    $router->post('/groups/{id}/individual-expenses/{itemId}', [IndividualExpenseController::class, 'update'], $auth);
    $router->post('/groups/{id}/individual-expenses/{itemId}/reverse', [IndividualExpenseController::class, 'reverse'], $auth);

    // Expenses (authenticated; admin-only writes enforced in ExpenseService)
    $router->get('/groups/{id}/expenses/create', [ExpenseController::class, 'create'], $auth);
    $router->post('/groups/{id}/expenses', [ExpenseController::class, 'store'], $auth);
    $router->get('/groups/{id}/expenses/{expenseId}/edit', [ExpenseController::class, 'edit'], $auth);
    $router->post('/groups/{id}/expenses/{expenseId}', [ExpenseController::class, 'update'], $auth);
    $router->post('/groups/{id}/expenses/{expenseId}/reverse', [ExpenseController::class, 'reverse'], $auth);
    $router->post('/groups/{id}/expenses/{expenseId}/delete', [ExpenseController::class, 'destroy'], $auth);

    // CSV Export (authenticated; active group membership enforced in ExportService)
    $router->get('/groups/{id}/export', [ExportController::class, 'groupCsv'], $auth);
};
