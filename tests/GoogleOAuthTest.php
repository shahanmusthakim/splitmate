<?php

declare(strict_types=1);

/**
 * Automated tests for Google OAuth 2.0 Authentication & Account Linking.
 *
 * Uses an isolated in-memory SQLite PDO instance and mocked GoogleClientInterface
 * so tests run offline without touching real Google accounts or MariaDB.
 *
 * Run: php tests/GoogleOAuthTest.php
 */

define('SPLITMATE_TESTING', true);
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(BASE_PATH . '/app');

use App\Controllers\GoogleAuthController;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Middleware\CsrfMiddleware;
use App\Models\OAuthAccount;
use App\Models\User;
use App\Services\AuthService;
use App\Services\GoogleClientInterface;
use App\Services\GoogleOAuthService;

if (!isset($_SESSION)) {
    $_SESSION = [];
}

final class MockGoogleClient implements GoogleClientInterface
{
    public bool $configured = true;
    /** @var array<string, mixed>|null */
    public ?array $payload = null;
    public ?string $lastState = null;

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function createAuthUrl(string $state): string
    {
        $this->lastState = $state;
        return 'https://accounts.google.com/o/oauth2/v2/auth?state=' . urlencode($state);
    }

    public function verifyAuthorizationCode(string $code): ?array
    {
        return $code !== '' ? $this->payload : null;
    }
}

final class GoogleOAuthTestRunner
{
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $tests = [
            'testNewGoogleUserRegistration',
            'testExistingLinkedGoogleUserLoginBySub',
            'testUnverifiedGoogleEmailRejected',
            'testInvalidIdTokenRejected',
            'testInvalidAndReplayedOAuthStateRejected',
            'testExistingEmailAccountConflictPreventsSilentMerge',
            'testSecureAccountLinkingAndDuplicateSubGuard',
            'testSecureAccountUnlinkingRequiresPasswordFirst',
            'testSessionAndCsrfTokenRotateOnGoogleLogin',
            'testAdminAndMemberRolesPreservedAcrossGoogleAuth',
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
        $pdo->exec('PRAGMA foreign_keys = ON');

        $pdo->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                full_name VARCHAR(100) NOT NULL,
                email VARCHAR(255) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NULL DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $pdo->exec(
            'CREATE TABLE oauth_accounts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                provider VARCHAR(32) NOT NULL DEFAULT "google",
                provider_user_id VARCHAR(255) NOT NULL,
                provider_email VARCHAR(255) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (provider, provider_user_id),
                UNIQUE (user_id, provider),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            )'
        );

        $pdo->exec(
            'CREATE TABLE groups (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name VARCHAR(100) NOT NULL,
                created_by INTEGER NOT NULL
            )'
        );

        $pdo->exec(
            'CREATE TABLE group_members (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                role TEXT NOT NULL DEFAULT "member",
                status TEXT NOT NULL DEFAULT "active"
            )'
        );

        return $pdo;
    }

    private function makeService(PDO $pdo, MockGoogleClient $client): GoogleOAuthService
    {
        return new GoogleOAuthService($client, new User($pdo), new OAuthAccount($pdo));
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

    private function testNewGoogleUserRegistration(PDO $pdo): void
    {
        $client = new MockGoogleClient();
        $client->payload = [
            'sub'            => 'google-sub-1001',
            'email'          => 'newgoogle@example.com',
            'email_verified' => true,
            'name'           => 'Nadia Rahman',
        ];
        $service = $this->makeService($pdo, $client);

        $authUrl = $service->beginAuth('auth');
        $this->assertTrue(str_starts_with($authUrl, 'https://accounts.google.com/'), 'Generates Google auth URL');
        $this->assertTrue(is_string($client->lastState) && strlen($client->lastState) === 64, 'Generates 64-hex state');

        $result = $service->handleCallback(['code' => 'auth-code-1', 'state' => $client->lastState]);
        $this->assertTrue($result['success'], 'Registration callback succeeds');
        $this->assertSame('/dashboard', $result['redirect'], 'Redirects to dashboard');
        $this->assertTrue(!empty($result['is_new_user']), 'Marks as new user');

        $uid = Auth::id();
        $this->assertTrue($uid !== null && $uid > 0, 'User is logged in after registration');
        $this->assertTrue(!(new User($pdo))->hasPassword($uid), 'Google-only user has NULL password_hash');

        $oauthRow = (new OAuthAccount($pdo))->findByProviderUserId('google', 'google-sub-1001');
        $this->assertTrue($oauthRow !== null, 'oauth_accounts row created');
        $this->assertSame($uid, (int) $oauthRow['user_id'], 'OAuth row points to created user');
    }

    private function testExistingLinkedGoogleUserLoginBySub(PDO $pdo): void
    {
        $users = new User($pdo);
        $oauth = new OAuthAccount($pdo);
        $userId = $users->createWithoutPassword('Existing Google User', 'old-alias@example.com');
        $oauth->create($userId, 'google', 'google-sub-2002', 'old-alias@example.com');

        $client = new MockGoogleClient();
        $client->payload = [
            'sub'            => 'google-sub-2002',
            'email'          => 'updated-alias@example.com',
            'email_verified' => true,
            'name'           => 'Updated Name',
        ];
        $service = $this->makeService($pdo, $client);

        $service->beginAuth('auth');
        $result = $service->handleCallback(['code' => 'code-2', 'state' => $client->lastState]);

        $this->assertTrue($result['success'], 'Linked Google user logs in');
        $this->assertSame($userId, Auth::id(), 'Matched by immutable sub rather than email');
        $this->assertSame('/dashboard', $result['redirect'], 'Redirects to dashboard');

        $refreshed = $oauth->findByProviderUserId('google', 'google-sub-2002');
        $this->assertSame('updated-alias@example.com', $refreshed['provider_email'] ?? null, 'Refreshes provider_email');
    }

    private function testUnverifiedGoogleEmailRejected(PDO $pdo): void
    {
        $client = new MockGoogleClient();
        $client->payload = [
            'sub'            => 'google-sub-3003',
            'email'          => 'unverified@example.com',
            'email_verified' => false,
            'name'           => 'Unverified User',
        ];
        $service = $this->makeService($pdo, $client);

        $service->beginAuth('auth');
        $result = $service->handleCallback(['code' => 'code-3', 'state' => $client->lastState]);

        $this->assertTrue(!$result['success'], 'Unverified email rejected');
        $this->assertSame(null, Auth::id(), 'User remains unauthenticated');
        $this->assertSame(null, (new User($pdo))->findByEmail('unverified@example.com'), 'No account created');
    }

    private function testInvalidIdTokenRejected(PDO $pdo): void
    {
        $client = new MockGoogleClient();
        $client->payload = null; // Simulates failed Google\Client::verifyIdToken()
        $service = $this->makeService($pdo, $client);

        $service->beginAuth('auth');
        $result = $service->handleCallback(['code' => 'tampered-code', 'state' => $client->lastState]);

        $this->assertTrue(!$result['success'], 'Invalid ID token rejected');
        $this->assertSame('/login', $result['redirect'], 'Redirects to login');
        $this->assertSame(null, Auth::id(), 'User not logged in');
    }

    private function testInvalidAndReplayedOAuthStateRejected(PDO $pdo): void
    {
        $client = new MockGoogleClient();
        $client->payload = [
            'sub'            => 'google-sub-4004',
            'email'          => 'valid@example.com',
            'email_verified' => true,
            'name'           => 'Valid User',
        ];
        $service = $this->makeService($pdo, $client);

        $service->beginAuth('auth');
        $validState = (string) $client->lastState;

        // Wrong state consumes and rejects
        $badResult = $service->handleCallback(['code' => 'code-4', 'state' => 'wrong-state']);
        $this->assertTrue(!$badResult['success'], 'Wrong state rejected');
        $this->assertSame(null, Auth::id(), 'No login on bad state');

        // Replaying the previously consumed state also fails
        $replayResult = $service->handleCallback(['code' => 'code-4', 'state' => $validState]);
        $this->assertTrue(!$replayResult['success'], 'Consumed state cannot be replayed');
    }

    private function testExistingEmailAccountConflictPreventsSilentMerge(PDO $pdo): void
    {
        $authService = new AuthService(new User($pdo));
        $reg = $authService->register([
            'full_name'        => 'Local User',
            'email'            => 'conflict@example.com',
            'password'         => 'Password123',
            'confirm_password' => 'Password123',
        ]);
        $this->assertTrue($reg['success'], 'Local account created');

        $client = new MockGoogleClient();
        $client->payload = [
            'sub'            => 'google-sub-5005',
            'email'          => 'conflict@example.com',
            'email_verified' => true,
            'name'           => 'Local User',
        ];
        $service = $this->makeService($pdo, $client);

        $service->beginAuth('auth');
        $result = $service->handleCallback(['code' => 'code-5', 'state' => $client->lastState]);

        $this->assertTrue(!$result['success'], 'Conflict prevents silent login/merge');
        $this->assertSame(null, Auth::id(), 'Not logged in on conflict');
        $this->assertTrue(
            str_contains($result['message'], 'connect Google from Profile'),
            'Prompts user to log in and link from Profile'
        );
        $this->assertSame(null, (new OAuthAccount($pdo))->findByProviderUserId('google', 'google-sub-5005'), 'Not silently linked');
    }

    private function testSecureAccountLinkingAndDuplicateSubGuard(PDO $pdo): void
    {
        $users = new User($pdo);
        $user1 = $users->create('User One', 'user1@example.com', password_hash('Password123', PASSWORD_DEFAULT));
        $user2 = $users->create('User Two', 'user2@example.com', password_hash('Password123', PASSWORD_DEFAULT));

        // Verify CSRF middleware blocks forged POST /profile/google/connect
        $csrfFailed = false;
        try {
            (new CsrfMiddleware())->handle(new Request('POST', '/profile/google/connect', '', [], [], []));
        } catch (HttpException $e) {
            $csrfFailed = $e->getStatus() === 403;
        }
        $this->assertTrue($csrfFailed, 'CSRF middleware blocks POST /profile/google/connect without token');

        $client = new MockGoogleClient();
        $client->payload = [
            'sub'            => 'google-sub-6006',
            'email'          => 'user1.gmail@example.com',
            'email_verified' => true,
            'name'           => 'User One',
        ];
        $service = $this->makeService($pdo, $client);

        // User 1 links Google
        Auth::login($user1);
        $service->beginAuth('link', $user1);
        $linkRes = $service->handleCallback(['code' => 'link-1', 'state' => $client->lastState], $user1);
        $this->assertTrue($linkRes['success'], 'User 1 links Google');
        $this->assertSame('/profile', $linkRes['redirect'], 'Returns to profile');

        // User 2 cannot link the same Google sub
        Auth::login($user2);
        $service->beginAuth('link', $user2);
        $dupRes = $service->handleCallback(['code' => 'link-2', 'state' => $client->lastState], $user2);
        $this->assertTrue(!$dupRes['success'], 'Same Google sub cannot link to second user');
        $this->assertSame(null, (new OAuthAccount($pdo))->findByUserIdAndProvider($user2, 'google'), 'User 2 remains unlinked');
    }

    private function testSecureAccountUnlinkingRequiresPasswordFirst(PDO $pdo): void
    {
        $client = new MockGoogleClient();
        $client->payload = [
            'sub'            => 'google-sub-7007',
            'email'          => 'googleonly@example.com',
            'email_verified' => true,
            'name'           => 'Google Only',
        ];
        $service = $this->makeService($pdo, $client);

        $service->beginAuth('auth');
        $service->handleCallback(['code' => 'code-7', 'state' => $client->lastState]);
        $uid = (int) Auth::id();

        // Cannot unlink without a password
        $blocked = $service->unlinkGoogle($uid);
        $this->assertTrue(!$blocked['success'], 'Blocks unlinking only login method');
        $this->assertTrue($service->getLinkedAccount($uid) !== null, 'Google link remains intact');

        // Password login rejected cleanly while password_hash is NULL
        $authService = new AuthService(new User($pdo));
        $pwAttempt = $authService->attemptLogin(['email' => 'googleonly@example.com', 'password' => 'anything']);
        $this->assertTrue(!$pwAttempt['success'], 'Password login fails when password_hash is NULL');

        // Set initial local password, then unlink succeeds
        $setPw = $authService->changePassword($uid, [
            'new_password'     => 'StrongPass99',
            'confirm_password' => 'StrongPass99',
        ]);
        $this->assertTrue($setPw['success'], 'Google-only user can set initial local password');

        $unlinked = $service->unlinkGoogle($uid);
        $this->assertTrue($unlinked['success'], 'Unlinking succeeds once password exists');
        $this->assertSame(null, $service->getLinkedAccount($uid), 'OAuth link removed');
    }

    private function testSessionAndCsrfTokenRotateOnGoogleLogin(PDO $pdo): void
    {
        $preLoginCsrf = Csrf::token();
        $client = new MockGoogleClient();
        $client->payload = [
            'sub'            => 'google-sub-8008',
            'email'          => 'rotate@example.com',
            'email_verified' => true,
            'name'           => 'Rotate User',
        ];
        $service = $this->makeService($pdo, $client);
        $service->beginAuth('auth');
        $res = $service->handleCallback(['code' => 'code-8', 'state' => $client->lastState]);

        $this->assertTrue($res['success'], 'Google login succeeds');
        $postLoginCsrf = Csrf::token();
        $this->assertTrue($preLoginCsrf !== $postLoginCsrf, 'CSRF token rotates on Google authentication');
    }

    private function testAdminAndMemberRolesPreservedAcrossGoogleAuth(PDO $pdo): void
    {
        $users = new User($pdo);
        $adminId = $users->create('Group Admin', 'admin@example.com', password_hash('AdminPass1', PASSWORD_DEFAULT));
        $memberId = $users->create('Group Member', 'member@example.com', password_hash('MemberPass1', PASSWORD_DEFAULT));

        $pdo->exec("INSERT INTO groups (name, created_by) VALUES ('Hostel A', {$adminId})");
        $groupId = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO group_members (group_id, user_id, role, status) VALUES ({$groupId}, {$adminId}, 'admin', 'active')");
        $pdo->exec("INSERT INTO group_members (group_id, user_id, role, status) VALUES ({$groupId}, {$memberId}, 'member', 'active')");

        $client = new MockGoogleClient();
        $service = $this->makeService($pdo, $client);

        // Link Admin to Google and log in via Google
        Auth::login($adminId);
        $client->payload = ['sub' => 'sub-admin', 'email' => 'admin@example.com', 'email_verified' => true, 'name' => 'Group Admin'];
        $service->beginAuth('link', $adminId);
        $this->assertTrue($service->handleCallback(['code' => 'a1', 'state' => $client->lastState], $adminId)['success'], 'Admin links Google');
        Auth::logout();

        $service->beginAuth('auth');
        $this->assertTrue($service->handleCallback(['code' => 'a2', 'state' => $client->lastState])['success'], 'Admin logs in with Google');

        // Verify GoogleAuthController::callback() extracts Request query params properly
        Auth::logout();
        $controller = new GoogleAuthController($service);
        $client->payload = ['sub' => 'sub-ctrl', 'email' => 'ctrl@example.com', 'email_verified' => true, 'name' => 'Controller User'];
        $service->beginAuth('auth');
        $controller->callback(new Request('GET', '/auth/google/callback', '', [
            'code'  => 'ctrl-code',
            'state' => $client->lastState,
        ], [], []));
        $this->assertTrue(Auth::id() !== null, 'GoogleAuthController::callback() authenticates user');

        // Brand-new Google user has zero admin roles
        Auth::logout();
        $client->payload = ['sub' => 'sub-fresh', 'email' => 'fresh@example.com', 'email_verified' => true, 'name' => 'Fresh User'];
        $service->beginAuth('auth');
        $this->assertTrue($service->handleCallback(['code' => 'f1', 'state' => $client->lastState])['success'], 'Fresh Google signup succeeds');
        $freshId = (int) Auth::id();

        $roles = $pdo->query("SELECT user_id, role FROM group_members WHERE group_id = {$groupId}")->fetchAll(PDO::FETCH_KEY_PAIR);
        $this->assertSame('admin', $roles[$adminId] ?? null, 'Admin role preserved');
        $this->assertSame('member', $roles[$memberId] ?? null, 'Member role preserved');
        $this->assertSame(null, $roles[$freshId] ?? null, 'New Google user gets no Admin or group privileges automatically');
    }
}

exit((new GoogleOAuthTestRunner())->run());
