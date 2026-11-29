<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Request;
use App\Core\View;
use App\Helpers\JsonResponse;
use Throwable;

/**
 * Foundation controller for the public home page and health endpoint.
 */
final class HomeController
{
    public function index(Request $request): void
    {
        View::render('home/index', [
            'title'   => Config::get('app.name', 'SplitMate') . ' — Shared Expense & Debt Tracker',
            'appName' => Config::get('app.name', 'SplitMate'),
        ]);
    }

    public function health(Request $request): void
    {
        try {
            $pdo = Database::connection();
            $pdo->query('SELECT 1');

            JsonResponse::success([
                'status'   => 'ok',
                'database' => 'connected',
            ]);
        } catch (Throwable $exception) {
            Logger::error('Health check failed: ' . $exception->getMessage());
            JsonResponse::error('Service unavailable.', 503);
        }
    }
}
