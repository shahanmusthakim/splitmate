<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\HomeController;
use App\Controllers\ProfileController;
use App\Core\Router;
use App\Middleware\AuthMiddleware;
use App\Middleware\GuestMiddleware;

/*
 * Web page routes.
 * Groups, expenses, settlements, and dashboard routes will be added in Phases 6-9.
 */
return static function (Router $router): void {
    $router->get('/', [HomeController::class, 'index']);

    // Guest-only authentication routes
    $router->get('/signup', [AuthController::class, 'showSignup'], [GuestMiddleware::class]);
    $router->post('/signup', [AuthController::class, 'signup'], [GuestMiddleware::class]);
    $router->get('/login', [AuthController::class, 'showLogin'], [GuestMiddleware::class]);
    $router->post('/login', [AuthController::class, 'login'], [GuestMiddleware::class]);

    // Authenticated routes
    $router->post('/logout', [AuthController::class, 'logout'], [AuthMiddleware::class]);
    $router->get('/profile', [ProfileController::class, 'show'], [AuthMiddleware::class]);
    $router->post('/profile', [ProfileController::class, 'update'], [AuthMiddleware::class]);
    $router->post('/profile/password', [ProfileController::class, 'updatePassword'], [AuthMiddleware::class]);
};
