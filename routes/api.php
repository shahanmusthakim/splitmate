<?php

declare(strict_types=1);

use App\Controllers\HomeController;
use App\Core\Router;

/*
 * JSON API routes for Fetch requests.
 * Feature endpoints will be added in Phases 5-9.
 */
return static function (Router $router): void {
    $router->get('/api/health', [HomeController::class, 'health']);
};
