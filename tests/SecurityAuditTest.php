<?php

declare(strict_types=1);

/**
 * Automated security and error-handling audit tests (Phase 10).
 *
 * Run: php tests/SecurityAuditTest.php
 */

define('SPLITMATE_TESTING', true);
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(BASE_PATH . '/app');

use App\Core\Csrf;
use App\Core\Database;
use App\Core\DbSessionHandler;
use App\Core\HttpException;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Router;
use App\Helpers\Html;
use App\Helpers\Validator;
use App\Middleware\CsrfMiddleware;
use App\Models\Expense;
use App\Models\ExpenseSplit;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\User;
use App\Services\ExpenseService;
use App\Services\GroupService;
use App\Services\SplitService;

if (!isset($_SESSION)) {
    $_SESSION = [];
}

final class SecurityAuditTestRunner
{
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $tests = [
            'testSqlInjectionPayloadsInSearchAreSafelyParameterized',
            'testInvalidDateFilterValuesAreSanitized',
            'testHtmlEscapingPreventsXss',
            'testCsrfMiddlewareAcceptsValidHeaderAndRejectsWrongToken',
            'testRouterReturns404And405Appropriately',
            'testLoggerRedactsSensitiveKeys',
            'testRequestHandlesApiEntrypointAndForwardedHttps',
            'testDatabaseBuildPdoOptionsConfiguresSslForCloudHosts',
            'testDbSessionHandlerReadsWritesDestroysAndGarbageCollects',
        ];

        foreach ($tests as $test) {
            $_SESSION = [];
            try {
                $this->{$test}();
                $this->passed++;
                echo "[PASS] {$test}\n";
            } catch (Throwable $e) {
                $this->failed++;
                echo "[FAIL] {$test}: {$e->getMessage()}\n";
            }
        }

        echo sprintf("\nResults: %d passed, %d failed\n", $this->passed, $this->failed);

        return $this->failed === 0 ? 0 : 1;
    }

    private function assertTrue(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(
                sprintf('%s (expected %s, got %s)', $message, var_export($expected, true), var_export($actual, true))
            );
        }
    }

    private function testSqlInjectionPayloadsInSearchAreSafelyParameterized(): void
    {
        $pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, full_name TEXT, email TEXT UNIQUE, password_hash TEXT, created_at TEXT, updated_at TEXT)');
        $pdo->exec('CREATE TABLE `groups` (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, description TEXT, created_by INTEGER, currency_code TEXT, group_type TEXT DEFAULT "one_time", start_date DATE DEFAULT "2026-01-01", end_date DATE NULL, status TEXT DEFAULT "active", closed_at DATETIME NULL, closed_by INTEGER NULL, created_at TEXT)');
        $pdo->exec('CREATE TABLE group_members (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER, user_id INTEGER, role TEXT, status TEXT, joined_at TEXT)');
        $pdo->exec('CREATE TABLE financial_periods (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER, period_key TEXT, label TEXT, start_date DATE, end_date DATE, status TEXT DEFAULT "open", published_at DATETIME, published_by INTEGER, closed_at DATETIME, closed_by INTEGER, created_by INTEGER, created_at TEXT)');
        $pdo->exec('CREATE TABLE expenses (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER, paid_by INTEGER NULL, financial_period_id INTEGER NULL, category TEXT DEFAULT "other", description TEXT, amount DECIMAL(10,2), expense_date DATE, status TEXT DEFAULT "active", created_by INTEGER, created_at TEXT, updated_by INTEGER NULL, updated_at DATETIME NULL, reversed_by INTEGER NULL, reversed_at DATETIME NULL, reversal_reason TEXT NULL)');
        $pdo->exec('CREATE TABLE expense_splits (id INTEGER PRIMARY KEY AUTOINCREMENT, expense_id INTEGER, user_id INTEGER, amount DECIMAL(10,2))');
        $pdo->exec('CREATE TABLE group_deposits (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER, user_id INTEGER, financial_period_id INTEGER NULL, amount DECIMAL(10,2), payment_method TEXT, note TEXT, deposit_date DATE, status TEXT DEFAULT "active", created_by INTEGER, created_at TEXT, updated_by INTEGER NULL, updated_at DATETIME NULL, reversed_by INTEGER NULL, reversed_at DATETIME NULL, reversal_reason TEXT NULL)');
        $pdo->exec('CREATE TABLE membership_history (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER, user_id INTEGER, role TEXT, effective_from DATE, effective_to DATE NULL, added_by INTEGER NULL, removed_by INTEGER NULL, note TEXT, created_at TEXT)');
        $pdo->exec('CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER, actor_user_id INTEGER, entity_type TEXT, entity_id INTEGER, action TEXT, target_user_id INTEGER NULL, before_state TEXT, after_state TEXT, reason TEXT, created_at TEXT)');
        $pdo->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, group_id INTEGER, notification_type TEXT, title TEXT, message TEXT, related_entity_type TEXT, related_entity_id INTEGER NULL, is_read INTEGER DEFAULT 0, read_at DATETIME NULL, created_at TEXT)');

        Database::setConnection($pdo);
        $alice = (new User($pdo))->create('Alice', 'alice@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $gs = new GroupService(new Group($pdo), new GroupMember($pdo), new User($pdo));
        $gid = (int) $gs->create($alice, ['name' => 'Test', 'currency_code' => 'USD', 'start_date' => '2026-11-01'])['group_id'];

        $es = new ExpenseService(new Expense($pdo), new ExpenseSplit($pdo), new GroupMember($pdo), $gs, new SplitService());
        $es->create($gid, $alice, [
            'description' => 'Normal Lunch', 'amount' => '12.00', 'expense_date' => '2026-11-30',
            'paid_by' => (string) $alice, 'participants' => [(string) $alice],
        ]);

        // Classic SQL injection payloads must return 0 matches and leave tables intact
        $sqli = $es->listForGroup($gid, $alice, ['q' => "' OR '1'='1'; DROP TABLE expenses; --"]);
        $this->assertSame(0, $sqli['total'], 'SQLi payload in search must be treated as literal string');

        $count = (int) $pdo->query('SELECT COUNT(*) FROM expenses')->fetchColumn();
        $this->assertSame(1, $count, 'expenses table remains intact');
    }

    private function testInvalidDateFilterValuesAreSanitized(): void
    {
        $this->assertSame('2026-11-30', Validator::sanitizeDateFilter(' 2026-11-30 '), 'Valid YYYY-MM-DD kept');
        $this->assertSame('', Validator::sanitizeDateFilter('2026-02-30'), 'Impossible calendar date rejected');
        $this->assertSame('', Validator::sanitizeDateFilter("' OR 1=1 --"), 'SQLi string rejected');
        $this->assertSame('', Validator::sanitizeDateFilter('not-a-date'), 'Malformed date rejected');
    }

    private function testHtmlEscapingPreventsXss(): void
    {
        $payload = '<script>alert("xss")</script>\'&';
        $escaped = Html::e($payload);
        $this->assertTrue(!str_contains($escaped, '<script>'), 'Script tags must be escaped');
        $this->assertSame('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;&#039;&amp;', $escaped, 'Quotes and ampersands escaped');
    }

    private function testCsrfMiddlewareAcceptsValidHeaderAndRejectsWrongToken(): void
    {
        $token = Csrf::token();
        $mw = new CsrfMiddleware();

        // Valid token via X-CSRF-Token header
        $validReq = new Request('POST', '/groups/1/members', '', [], [], ['HTTP_X_CSRF_TOKEN' => $token]);
        $mw->handle($validReq); // Should not throw

        // Wrong token must throw 403
        $badReq = new Request('POST', '/groups/1/members', '', [], [], ['HTTP_X_CSRF_TOKEN' => 'wrong']);
        $blocked = false;
        try {
            $mw->handle($badReq);
        } catch (HttpException $e) {
            $blocked = $e->getStatus() === 403;
        }
        $this->assertTrue($blocked, 'Invalid CSRF token must be rejected with 403');
    }

    private function testRouterReturns404And405Appropriately(): void
    {
        $router = new Router();
        $router->get('/ping', static function (): void {});

        $status404 = 0;
        try {
            $router->dispatch(new Request('GET', '/nope', '', [], [], []));
        } catch (HttpException $e) {
            $status404 = $e->getStatus();
        }
        $this->assertSame(404, $status404, 'Unknown path throws 404');

        $status405 = 0;
        try {
            $router->dispatch(new Request('POST', '/ping', '', [], [], []));
        } catch (HttpException $e) {
            $status405 = $e->getStatus();
        }
        $this->assertSame(405, $status405, 'Wrong HTTP method on known path throws 405');
    }

    private function testLoggerRedactsSensitiveKeys(): void
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'splitmate_log_test_' . bin2hex(random_bytes(4));
        mkdir($dir, 0775, true);

        try {
            Logger::init($dir);
            Logger::info('Audit log test', [
                'email'    => 'alice@example.com',
                'password' => 'SuperSecret123',
                'token'    => 'abc-secret',
            ]);

            $logFile = $dir . DIRECTORY_SEPARATOR . 'app-' . date('Y-m-d') . '.log';
            $content = (string) file_get_contents($logFile);
            $this->assertTrue(!str_contains($content, 'SuperSecret123'), 'Plaintext password must be redacted from logs');
            $this->assertTrue(!str_contains($content, 'abc-secret'), 'Token must be redacted from logs');
            $this->assertTrue(str_contains($content, '[redacted]'), 'Redacted marker present');
        } finally {
            array_map('unlink', glob($dir . DIRECTORY_SEPARATOR . '*') ?: []);
            @rmdir($dir);
        }
    }

    private function testRequestHandlesApiEntrypointAndForwardedHttps(): void
    {
        $origServer = $_SERVER;
        try {
            $_SERVER = [
                'REQUEST_METHOD'        => 'GET',
                'REQUEST_URI'           => '/api/dashboard',
                'SCRIPT_NAME'           => '/api/index.php',
                'HTTP_X_FORWARDED_PROTO'=> 'https',
            ];
            $vercelReq = Request::capture();
            $this->assertSame('', $vercelReq->basePath(), 'Vercel /api/index.php must keep empty basePath');
            $this->assertSame('/api/dashboard', $vercelReq->path(), 'Vercel /api/index.php must preserve /api/* route path');
            $this->assertTrue($vercelReq->isSecure(), 'Forwarded HTTPS header must mark request as secure');

            $_SERVER = [
                'REQUEST_METHOD' => 'GET',
                'REQUEST_URI'    => '/SplitMate/login',
                'SCRIPT_NAME'    => '/SplitMate/public/index.php',
            ];
            $xamppReq = Request::capture();
            $this->assertSame('/SplitMate', $xamppReq->basePath(), 'XAMPP subdirectory basePath remains preserved');
            $this->assertSame('/login', $xamppReq->path(), 'XAMPP subdirectory route path resolves cleanly');
            $this->assertTrue(!$xamppReq->isSecure(), 'Plain HTTP request is not secure');
        } finally {
            $_SERVER = $origServer;
        }
    }

    private function testDatabaseBuildPdoOptionsConfiguresSslForCloudHosts(): void
    {
        $localOpts = Database::buildPdoOptions(['ssl_mode' => 'disabled']);
        $this->assertTrue(
            !array_key_exists(PDO::MYSQL_ATTR_SSL_CA, $localOpts),
            'Disabled SSL mode does not attach SSL options'
        );

        $fakePem = "-----BEGIN CERTIFICATE-----\nFAKECERTDATA\n-----END CERTIFICATE-----";
        $cloudOpts = Database::buildPdoOptions([
            'ssl_mode'   => 'required',
            'ssl_ca'     => $fakePem,
            'ssl_verify' => true,
        ]);

        $caFile = $cloudOpts[PDO::MYSQL_ATTR_SSL_CA] ?? null;
        try {
            $this->assertTrue(is_string($caFile) && is_file($caFile), 'Inline PEM cert materializes to a readable CA file');
            $this->assertSame(true, $cloudOpts[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] ?? null, 'SSL verification enabled');
        } finally {
            if (is_string($caFile) && is_file($caFile)) {
                @unlink($caFile);
            }
        }
    }

    private function testDbSessionHandlerReadsWritesDestroysAndGarbageCollects(): void
    {
        $pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('CREATE TABLE sessions (id TEXT PRIMARY KEY, payload TEXT NOT NULL, last_activity INTEGER NOT NULL)');

        $handler = new DbSessionHandler($pdo);
        $this->assertTrue($handler->open('', 'splitmate_session'), 'Session open succeeds');
        $this->assertSame('', $handler->read('missing-id'), 'Missing session returns empty payload');

        $this->assertTrue($handler->write('sess-1', 'user|i:42;'), 'Session write succeeds');
        $this->assertSame('user|i:42;', $handler->read('sess-1'), 'Session read returns saved payload');

        $this->assertTrue($handler->write('sess-1', 'user|i:99;'), 'Session upsert updates payload');
        $this->assertSame('user|i:99;', $handler->read('sess-1'), 'Updated payload persists');

        $pdo->exec("INSERT INTO sessions (id, payload, last_activity) VALUES ('expired-1', 'old', 1)");
        $deleted = $handler->gc(60);
        $this->assertSame(1, $deleted, 'Garbage collection clears expired session row');
        $this->assertSame('', $handler->read('expired-1'), 'Expired session removed');

        $this->assertTrue($handler->destroy('sess-1'), 'Session destroy removes active row');
        $this->assertSame('', $handler->read('sess-1'), 'Destroyed session reads empty');
    }
}

exit((new SecurityAuditTestRunner())->run());
