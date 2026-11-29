<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;

/**
 * A middleware inspects the request before the controller runs.
 * To reject the request it throws an HttpException; otherwise it returns.
 */
interface Middleware
{
    public function handle(Request $request): void;
}
