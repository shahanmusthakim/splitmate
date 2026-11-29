<?php

declare(strict_types=1);

use App\Controllers\HomeController;
use App\Core\Router;

/*
 * Web page routes.
 * Feature routes (auth, groups, expenses, settlements) will be added
 * in Phases 5-9.
 */
return static function (Router $router): void {
    $router->get('/', [HomeController::class, 'index']);
};
