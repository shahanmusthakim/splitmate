<?php

declare(strict_types=1);

namespace App\Core;

use App\Middleware\Middleware;
use Closure;
use InvalidArgumentException;

/**
 * Simple router.
 *
 * Routes are registered in routes/web.php and routes/api.php:
 *
 *   $router->get('/groups/{id}', [GroupController::class, 'show'], [AuthMiddleware::class]);
 *
 * {name} placeholders match one URL segment and are passed to the
 * controller method, in order, after the Request object.
 */
final class Router
{
    /** @var array<int, array{method: string, path: string, pattern: string, handler: array{0: class-string, 1: string}|Closure, middleware: array<int, class-string<Middleware>>}> */
    private array $routes = [];

    /**
     * @param array{0: class-string, 1: string}|Closure $handler
     * @param array<int, class-string<Middleware>> $middleware
     */
    public function get(string $path, array|Closure $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    /**
     * @param array{0: class-string, 1: string}|Closure $handler
     * @param array<int, class-string<Middleware>> $middleware
     */
    public function post(string $path, array|Closure $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    /**
     * @param array{0: class-string, 1: string}|Closure $handler
     * @param array<int, class-string<Middleware>> $middleware
     */
    public function delete(string $path, array|Closure $handler, array $middleware = []): void
    {
        $this->add('DELETE', $path, $handler, $middleware);
    }

    /**
     * @param array{0: class-string, 1: string}|Closure $handler
     * @param array<int, class-string<Middleware>> $middleware
     */
    public function add(string $method, string $path, array|Closure $handler, array $middleware = []): void
    {
        if (is_array($handler) && (count($handler) !== 2 || !is_string($handler[0]) || !is_string($handler[1]))) {
            throw new InvalidArgumentException("Invalid handler for route {$method} {$path}.");
        }

        $this->routes[] = [
            'method'     => strtoupper($method),
            'path'       => $path,
            'pattern'    => $this->compile($path),
            'handler'    => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(Request $request): void
    {
        $pathMatchedOtherMethod = false;

        foreach ($this->routes as $route) {
            if (!preg_match($route['pattern'], $request->path(), $matches)) {
                continue;
            }

            if ($route['method'] !== $request->method()) {
                $pathMatchedOtherMethod = true;
                continue;
            }

            foreach ($route['middleware'] as $middlewareClass) {
                (new $middlewareClass())->handle($request);
            }

            // Keep only named placeholder values, in declaration order.
            $params = array_values(array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY));

            $this->call($route['handler'], $request, $params);

            return;
        }

        throw new HttpException($pathMatchedOtherMethod ? 405 : 404);
    }

    /** Converts "/groups/{id}" into the regex "#^/groups/(?P<id>[^/]+)$#". */
    private function compile(string $path): string
    {
        $segments = explode('/', trim($path, '/'));

        $regexParts = array_map(static function (string $segment): string {
            if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)\}$/', $segment, $match)) {
                return '(?P<' . $match[1] . '>[^/]+)';
            }

            return preg_quote($segment, '#');
        }, $segments);

        return '#^/' . implode('/', $regexParts) . '$#';
    }

    /**
     * @param array{0: class-string, 1: string}|Closure $handler
     * @param array<int, string> $params
     */
    private function call(array|Closure $handler, Request $request, array $params): void
    {
        if ($handler instanceof Closure) {
            $handler($request, ...$params);

            return;
        }

        [$class, $method] = $handler;
        (new $class())->{$method}($request, ...$params);
    }
}
