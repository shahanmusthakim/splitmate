<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Autoloader;

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/Autoloader.php';
Autoloader::register(BASE_PATH . '/app');

(new App(BASE_PATH))->run();
