<?php

declare(strict_types=1);

use App\Core\Env;

/*
 * Application configuration.
 * Contains no secrets — real values come from the .env file.
 */
$isVercelRemoteDb = Env::get('VERCEL') !== null
    && !in_array(Env::get('DB_HOST', '127.0.0.1'), ['', '127.0.0.1', 'localhost'], true);

return [
    'name'     => Env::get('APP_NAME', 'SplitMate'),
    'env'      => Env::get('APP_ENV', 'production'),

    // Never enable on a shared or public server: shows error details.
    'debug'    => Env::bool('APP_DEBUG', false),

    'timezone' => Env::get('APP_TIMEZONE', 'UTC'),
    'log_path' => BASE_PATH . '/storage/logs',

    'session'  => [
        'driver'   => Env::get('SESSION_DRIVER', $isVercelRemoteDb ? 'database' : 'file'),
        'name'     => Env::get('SESSION_NAME', 'splitmate_session'),
        // Strict: the cookie is never sent on cross-site requests (CSRF defence in depth).
        'samesite' => Env::get('SESSION_SAMESITE', 'Strict'),
    ],
];
