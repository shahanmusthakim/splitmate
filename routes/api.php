<?php

declare(strict_types=1);

use App\Controllers\ExpenseController;
use App\Controllers\HomeController;
use App\Core\Router;
use App\Middleware\AuthMiddleware;

/*
 * JSON API routes for Fetch requests.
 * Balance, settlement, and dashboard endpoints will be added in Phases 8-9.
 */
return static function (Router $router): void {
    $router->get('/api/health', [HomeController::class, 'health']);
    $router->get('/api/groups/{id}/expenses', [ExpenseController::class, 'apiList'], [AuthMiddleware::class]);
};
