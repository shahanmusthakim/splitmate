<?php

declare(strict_types=1);

namespace App\Core;

use App\Middleware\CsrfMiddleware;
use Closure;

/**
 * Application bootstrap. Called once per request by public/index.php.
 *
 * Order matters:
 *  1. Logging + error handling first, so later failures are caught.
 *  2. .env, then config/*.php (config files read from .env).
 *  3. Request, session and CSRF check.
 *  4. Routes are loaded and the matching controller runs.
 */
final class App
{
    public function __construct(private string $basePath)
    {
    }

    public function run(): void
    {
        Logger::init($this->basePath . '/storage/logs');
        ErrorHandler::register($this->basePath . '/views');

        Env::load($this->basePath . '/.env');
        Config::load($this->basePath . '/config');

        ErrorHandler::setDebug((bool) Config::get('app.debug', false));
        date_default_timezone_set((string) Config::get('app.timezone', 'UTC'));

        $this->sendSecurityHeaders();

        $request = Request::capture();
        Url::setBasePath($request->basePath());
        View::init($this->basePath . '/views');

        Session::start(Config::get('app.session'), $request->isSecure());
        (new CsrfMiddleware())->handle($request);

        $router = new Router();
        $this->loadRoutes($router, $this->basePath . '/routes/web.php');
        $this->loadRoutes($router, $this->basePath . '/routes/api.php');

        $router->dispatch($request);
    }

    private function loadRoutes(Router $router, string $file): void
    {
        $register = require $file;

        if ($register instanceof Closure) {
            $register($router);
        }
    }

    private function sendSecurityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');     // No MIME type guessing.
        header('X-Frame-Options: DENY');               // No clickjacking via iframes.
        header('Referrer-Policy: same-origin');
        header_remove('X-Powered-By');                 // Do not advertise the PHP version.
    }
}
