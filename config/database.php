<?php

declare(strict_types=1);

use App\Core\Env;

/*
 * Database configuration.
 * Credentials are read from .env (outside public/, ignored by Git).
 * This file is safe to commit because it contains no secrets.
 */
return [
    'host'       => Env::get('DB_HOST', '127.0.0.1'),
    'port'       => (int) Env::get('DB_PORT', '3306'),
    'database'   => Env::get('DB_DATABASE', 'splitmate'),
    'username'   => Env::get('DB_USERNAME', 'root'),
    'password'   => Env::get('DB_PASSWORD', ''),
    'charset'    => 'utf8mb4',
    'ssl_mode'   => Env::get('DB_SSL_MODE', 'disabled'),
    'ssl_ca'     => Env::get('DB_SSL_CA', ''),
    'ssl_verify' => Env::bool('DB_SSL_VERIFY', true),
];
