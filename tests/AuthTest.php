<?php

declare(strict_types=1);

/**
 * Automated tests for Phase 5 Authentication & Profile features.
 *
 * Uses an isolated in-memory SQLite PDO instance so tests run reliably
 * without mutating the development MySQL database.
 *
 * Run: php tests/AuthTest.php
 */

define('SPLITMATE_TESTING', true);
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(BASE_PATH . '/app');

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\GuestMiddleware;
use App\Models\User;
use App\Services\AuthService;

// Ensure $_SESSION is available in CLI without sending headers.
if (!isset($_SESSION)) {
    $_SESSION = [];
}

final class AuthTestRunner
{
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $tests = [
            'testSuccessfulSignup',
            'testDuplicateEmailRejected',
            'testInvalidEmailRejected',
            'testWeakOrMissingPasswordRejected',
            'testSuccessfulLogin',
            'testIncorrectPasswordAndUnknownEmailUseGenericMessage',
            'testLogoutClearsAuthentication',
            'testProtectedRouteBlockedWhenLoggedOut',
            'testGuestRouteBlockedWhenLoggedIn',
            'testCsrfMiddlewareRejectsMissingToken',
            'testChangePasswordRequiresCurrentPassword',
            'testEditProfileUpdatesDisplayName',
        ];

        foreach ($tests as $test) {
            $pdo = $this->createInMemoryDb();
            Database::setConnection($pdo);
            $_SESSION = [];
            Auth::resetCache();

            try {
                $this->{$test}($pdo);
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

    private function createInMemoryDb(): PDO
    {
        $pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        $pdo->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                full_name VARCHAR(100) NOT NULL,
                email VARCHAR(255) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )'
        );

        return $pdo;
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

    private function testSuccessfulSignup(PDO $pdo): void
    {
        $service = new AuthService(new User($pdo));
        $result = $service->register([
            'full_name'        => 'Alice Johnson',
            'email'            => 'Alice@Example.com',
            'password'         => 'Secret123',
            'confirm_password' => 'Secret123',
        ]);

        $this->assertTrue($result['success'], 'Signup should succeed');
        $this->assertTrue($result['user_id'] !== null && $result['user_id'] > 0, 'User ID should be returned');

        $stored = (new User($pdo))->findByEmailWithPassword('alice@example.com');
        $this->assertTrue($stored !== null, 'User should exist in DB with normalized lowercase email');
        $this->assertTrue($stored['password_hash'] !== 'Secret123', 'Password must not be stored in plaintext');
        $this->assertTrue(password_verify('Secret123', $stored['password_hash']), 'Stored hash must verify with password_verify');
    }

    private function testDuplicateEmailRejected(PDO $pdo): void
    {
        $service = new AuthService(new User($pdo));
        $first = $service->register([
            'full_name'        => 'Alice Johnson',
            'email'            => 'alice@example.com',
            'password'         => 'Secret123',
            'confirm_password' => 'Secret123',
        ]);
        $this->assertTrue($first['success'], 'First signup should succeed');

        $duplicate = $service->register([
            'full_name'        => 'Alice Two',
            'email'            => 'ALICE@example.com',
            'password'         => 'Secret123',
            'confirm_password' => 'Secret123',
        ]);

        $this->assertTrue(!$duplicate['success'], 'Duplicate email must fail');
        $this->assertSame('An account with this email already exists.', $duplicate['errors']['email'] ?? null, 'Duplicate email message');
    }

    private function testInvalidEmailRejected(PDO $pdo): void
    {
        $service = new AuthService(new User($pdo));
        $result = $service->register([
            'full_name'        => 'Alice Johnson',
            'email'            => 'not-an-email',
            'password'         => 'Secret123',
            'confirm_password' => 'Secret123',
        ]);

        $this->assertTrue(!$result['success'], 'Invalid email must fail');
        $this->assertTrue(isset($result['errors']['email']), 'Email error should be present');
    }

    private function testWeakOrMissingPasswordRejected(PDO $pdo): void
    {
        $service = new AuthService(new User($pdo));

        $missing = $service->register([
            'full_name'        => 'Alice Johnson',
            'email'            => 'alice@example.com',
            'password'         => '',
            'confirm_password' => '',
        ]);
        $this->assertTrue(!$missing['success'] && isset($missing['errors']['password']), 'Missing password must fail');

        $weak = $service->register([
            'full_name'        => 'Alice Johnson',
            'email'            => 'alice@example.com',
            'password'         => 'weakpass',
            'confirm_password' => 'weakpass',
        ]);
        $this->assertTrue(!$weak['success'] && isset($weak['errors']['password']), 'Weak password without uppercase/digit must fail');

        $mismatch = $service->register([
            'full_name'        => 'Alice Johnson',
            'email'            => 'alice@example.com',
            'password'         => 'Secret123',
            'confirm_password' => 'Different123',
        ]);
        $this->assertTrue(!$mismatch['success'] && isset($mismatch['errors']['confirm_password']), 'Password mismatch must fail');
    }

    private function testSuccessfulLogin(PDO $pdo): void
    {
        $service = new AuthService(new User($pdo));
        $service->register([
            'full_name'        => 'Alice Johnson',
            'email'            => 'alice@example.com',
            'password'         => 'Secret123',
            'confirm_password' => 'Secret123',
        ]);

        $preLoginCsrf = Csrf::token();
        $login = $service->attemptLogin([
            'email'    => 'alice@example.com',
            'password' => 'Secret123',
        ]);

        $this->assertTrue($login['success'], 'Valid credentials should log in');
        $this->assertTrue(Auth::check(), 'Auth::check() should be true');
        $this->assertSame('Alice Johnson', Auth::user()['full_name'] ?? null, 'Auth::user() should return user details');
        $this->assertTrue(!isset(Auth::user()['password_hash']), 'Auth::user() must not expose password_hash');
        $this->assertTrue(Csrf::token() !== $preLoginCsrf, 'CSRF token should rotate on login');
    }

    private function testIncorrectPasswordAndUnknownEmailUseGenericMessage(PDO $pdo): void
    {
        $service = new AuthService(new User($pdo));
        $service->register([
            'full_name'        => 'Alice Johnson',
            'email'            => 'alice@example.com',
            'password'         => 'Secret123',
            'confirm_password' => 'Secret123',
        ]);

        $wrongPw = $service->attemptLogin([
            'email'    => 'alice@example.com',
            'password' => 'WrongPass1',
        ]);

        $unknownEmail = $service->attemptLogin([
            'email'    => 'nobody@example.com',
            'password' => 'WrongPass1',
        ]);

        $this->assertTrue(!$wrongPw['success'] && !Auth::check(), 'Wrong password must not log in');
        $this->assertTrue(!$unknownEmail['success'] && !Auth::check(), 'Unknown email must not log in');
        $this->assertSame('Invalid email or password.', $wrongPw['message'], 'Generic message for wrong password');
        $this->assertSame($wrongPw['message'], $unknownEmail['message'], 'Error message must not reveal whether email exists');
    }

    private function testLogoutClearsAuthentication(PDO $pdo): void
    {
        $service = new AuthService(new User($pdo));
        $service->register([
            'full_name'        => 'Alice Johnson',
            'email'            => 'alice@example.com',
            'password'         => 'Secret123',
            'confirm_password' => 'Secret123',
        ]);
        $service->attemptLogin(['email' => 'alice@example.com', 'password' => 'Secret123']);
        $this->assertTrue(Auth::check(), 'User should be logged in before logout');

        $service->logout();
        $this->assertTrue(!Auth::check(), 'Auth::check() should be false after logout');
        $this->assertSame(null, Auth::id(), 'Auth::id() should be null after logout');
    }

    private function testProtectedRouteBlockedWhenLoggedOut(PDO $pdo): void
    {
        $middleware = new AuthMiddleware();
        $request = new Request('GET', '/profile', '', [], [], []);

        $blocked = false;
        try {
            $middleware->handle($request);
        } catch (HttpException $e) {
            $blocked = $e->getStatus() === 401;
        }

        $this->assertTrue($blocked, 'Logged-out request to protected route must be blocked by AuthMiddleware');
    }

    private function testGuestRouteBlockedWhenLoggedIn(PDO $pdo): void
    {
        $service = new AuthService(new User($pdo));
        $service->register([
            'full_name'        => 'Alice Johnson',
            'email'            => 'alice@example.com',
            'password'         => 'Secret123',
            'confirm_password' => 'Secret123',
        ]);
        $service->attemptLogin(['email' => 'alice@example.com', 'password' => 'Secret123']);

        $middleware = new GuestMiddleware();
        $request = new Request('GET', '/login', '', [], [], []);

        $redirected = false;
        try {
            $middleware->handle($request);
        } catch (HttpException $e) {
            $redirected = $e->getStatus() === 302;
        }

        $this->assertTrue($redirected, 'Logged-in user should be redirected away from guest-only routes');
    }

    private function testCsrfMiddlewareRejectsMissingToken(PDO $pdo): void
    {
        Csrf::token();
        $middleware = new CsrfMiddleware();
        $request = new Request('POST', '/profile', '', [], ['full_name' => 'Test'], []);

        $rejected = false;
        try {
            $middleware->handle($request);
        } catch (HttpException $e) {
            $rejected = $e->getStatus() === 403;
        }

        $this->assertTrue($rejected, 'POST without CSRF token must return 403');
    }

    private function testChangePasswordRequiresCurrentPassword(PDO $pdo): void
    {
        $service = new AuthService(new User($pdo));
        $reg = $service->register([
            'full_name'        => 'Alice Johnson',
            'email'            => 'alice@example.com',
            'password'         => 'Secret123',
            'confirm_password' => 'Secret123',
        ]);
        $userId = (int) $reg['user_id'];

        $wrongCurrent = $service->changePassword($userId, [
            'current_password' => 'WrongCurrent1',
            'new_password'     => 'NewSecret456',
            'confirm_password' => 'NewSecret456',
        ]);
        $this->assertTrue(!$wrongCurrent['success'], 'Wrong current password must be rejected');
        $this->assertTrue(isset($wrongCurrent['errors']['current_password']), 'Current password error should be set');

        $validChange = $service->changePassword($userId, [
            'current_password' => 'Secret123',
            'new_password'     => 'NewSecret456',
            'confirm_password' => 'NewSecret456',
        ]);
        $this->assertTrue($validChange['success'], 'Valid password change should succeed');

        $oldLogin = $service->attemptLogin(['email' => 'alice@example.com', 'password' => 'Secret123']);
        $this->assertTrue(!$oldLogin['success'], 'Old password should no longer work');

        $newLogin = $service->attemptLogin(['email' => 'alice@example.com', 'password' => 'NewSecret456']);
        $this->assertTrue($newLogin['success'], 'New password should log in');
    }

    private function testEditProfileUpdatesDisplayName(PDO $pdo): void
    {
        $service = new AuthService(new User($pdo));
        $reg = $service->register([
            'full_name'        => 'Alice Johnson',
            'email'            => 'alice@example.com',
            'password'         => 'Secret123',
            'confirm_password' => 'Secret123',
        ]);
        $userId = (int) $reg['user_id'];
        $service->attemptLogin(['email' => 'alice@example.com', 'password' => 'Secret123']);

        $bad = $service->updateProfile($userId, ['full_name' => 'A']);
        $this->assertTrue(!$bad['success'] && isset($bad['errors']['full_name']), 'Short name must fail validation');

        $invalidChars = $service->updateProfile($userId, ['full_name' => 'Alice 123!']);
        $this->assertTrue(!$invalidChars['success'] && isset($invalidChars['errors']['full_name']), 'Digits/symbols in name must fail validation');

        $good = $service->updateProfile($userId, ['full_name' => "Alice O'Connor-Johnson"]);
        $this->assertTrue($good['success'], 'Valid name update should succeed');
        $this->assertSame("Alice O'Connor-Johnson", Auth::user()['full_name'] ?? null, 'Updated name should reflect immediately');
    }
}

exit((new AuthTestRunner())->run());
