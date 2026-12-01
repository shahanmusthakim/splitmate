<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Read-only view of the current HTTP request.
 *
 * Also works out the application's base path, so the same code runs at
 * http://splitmate.test/ (virtual host), http://localhost/SplitMate/
 * (root .htaccess fallback) and http://127.0.0.1:8000/ (php -S).
 */
final class Request
{
    /** @var array<string, mixed>|null */
    private ?array $jsonBody = null;

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, mixed> $server
     */
    public function __construct(
        private string $method,
        private string $path,
        private string $basePath,
        private array $query,
        private array $body,
        private array $server
    ) {
    }

    public static function capture(): self
    {
        $server = $_SERVER;
        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));

        // HTML forms can only send GET/POST; allow _method to express PUT/PATCH/DELETE.
        if ($method === 'POST' && isset($_POST['_method'])) {
            $override = strtoupper((string) $_POST['_method']);
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = $override;
            }
        }

        $uriPath = rawurldecode((string) (parse_url((string) ($server['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'));
        [$basePath, $path] = self::splitBasePath($uriPath, (string) ($server['SCRIPT_NAME'] ?? '/index.php'));

        return new self($method, $path, $basePath, $_GET, $_POST, $server);
    }

    /** @return array{0: string, 1: string} [basePath, routePath] */
    private static function splitBasePath(string $uriPath, string $scriptName): array
    {
        $scriptDir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');

        // Serverless front controllers mounted at /api/index.php (e.g. Vercel)
        // serve root URLs and /api/* endpoints rather than a subdirectory install.
        if (strtolower($scriptDir) === '/api') {
            return ['', self::normalize($uriPath)];
        }

        // e.g. "/SplitMate/public" and, for the root .htaccess fallback, "/SplitMate".
        $candidates = [$scriptDir];
        if (str_ends_with(strtolower($scriptDir), '/public')) {
            $candidates[] = substr($scriptDir, 0, -strlen('/public'));
        }

        foreach ($candidates as $candidate) {
            if ($candidate === '') {
                continue;
            }
            $length = strlen($candidate);
            // Case-insensitive because Apache on Windows accepts /splitmate and /SplitMate.
            if (strncasecmp($uriPath, $candidate, $length) === 0
                && (strlen($uriPath) === $length || $uriPath[$length] === '/')) {
                return [substr($uriPath, 0, $length), self::normalize(substr($uriPath, $length))];
            }
        }

        return ['', self::normalize($uriPath)];
    }

    private static function normalize(string $path): string
    {
        $path = '/' . trim($path, '/');

        return $path === '/' ? '/' : $path;
    }

    public function method(): string
    {
        return $this->method === 'HEAD' ? 'GET' : $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    /** URL prefix where the app is mounted, e.g. "/SplitMate" or "". */
    public function basePath(): string
    {
        return $this->basePath;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /** Value from the form body or a JSON request body. */
    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->json()[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return array_merge($this->json(), $this->body);
    }

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        $value = $this->server[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /** True for Fetch/API calls, which must receive JSON instead of HTML. */
    public function wantsJson(): bool
    {
        return str_starts_with($this->path, '/api/')
            || str_contains((string) $this->header('Accept'), 'application/json')
            || $this->header('X-Requested-With') === 'XMLHttpRequest';
    }

    public function isSecure(): bool
    {
        $https = strtolower((string) ($this->server['HTTPS'] ?? ''));
        if ($https !== '' && $https !== 'off') {
            return true;
        }

        $forwardedProto = strtolower(trim(explode(',', (string) ($this->server['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));

        return $forwardedProto === 'https'
            || (string) ($this->server['SERVER_PORT'] ?? '') === '443';
    }

    /** @return array<string, mixed> */
    private function json(): array
    {
        if ($this->jsonBody !== null) {
            return $this->jsonBody;
        }

        $this->jsonBody = [];
        $contentType = (string) ($this->server['CONTENT_TYPE'] ?? '');

        if (str_contains($contentType, 'application/json')) {
            $decoded = json_decode((string) file_get_contents('php://input'), true);
            $this->jsonBody = is_array($decoded) ? $decoded : [];
        }

        return $this->jsonBody;
    }
}
