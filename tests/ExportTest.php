<?php

declare(strict_types=1);

/**
 * Automated tests for Phase 9B CSV Export.
 *
 * Uses an isolated in-memory SQLite PDO instance matching database/schema.sql.
 * Run: php tests/ExportTest.php
 */

define('SPLITMATE_TESTING', true);
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(BASE_PATH . '/app');

use App\Controllers\ExportController;
use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Helpers\Csv;
use App\Models\Expense;
use App\Models\ExpenseSplit;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Settlement;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\ExpenseService;
use App\Services\ExportService;
use App\Services\GroupService;
use App\Services\SettlementService;
use App\Services\SplitService;

if (!isset($_SESSION)) {
    $_SESSION = [];
}

final class ExportTestRunner
{
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $tests = [
            'testAuthorizedExportContainsExpensesSettlementsAndNoPrivateData',
            'testEmptyGroupExportsValidHeaderOnlyCsv',
            'testSpecialCharactersCommasQuotesAndUnicodeRoundTripCleanly',
            'testFormulaInjectionPayloadsAreNeutralized',
            'testSafeFilenameSanitization',
            'testUnauthorizedAndInvalidGroupExportRejected',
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
                password_hash VARCHAR(255) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $pdo->exec(
            'CREATE TABLE `groups` (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name VARCHAR(100) NOT NULL,
                description VARCHAR(500) NULL,
                created_by INTEGER NOT NULL,
                currency_code CHAR(3) NOT NULL DEFAULT "USD",
                group_type TEXT NOT NULL DEFAULT "one_time",
                start_date DATE NOT NULL DEFAULT "2026-01-01",
                end_date DATE NULL,
                status TEXT NOT NULL DEFAULT "active",
                closed_at DATETIME NULL,
                closed_by INTEGER NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (closed_by) REFERENCES users(id) ON DELETE RESTRICT
            )'
        );
        $pdo->exec(
            'CREATE TABLE group_members (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                role TEXT NOT NULL DEFAULT "member",
                status TEXT NOT NULL DEFAULT "active",
                joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (group_id, user_id),
                FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
            )'
        );
        $pdo->exec(
            'CREATE TABLE financial_periods (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL,
                period_key CHAR(7) NOT NULL,
                label VARCHAR(100) NOT NULL,
                start_date DATE NOT NULL,
                end_date DATE NOT NULL,
                status TEXT NOT NULL DEFAULT "open",
                published_at DATETIME NULL,
                published_by INTEGER NULL,
                closed_at DATETIME NULL,
                closed_by INTEGER NULL,
                created_by INTEGER NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (group_id, period_key),
                FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE
            )'
        );
        $pdo->exec(
            'CREATE TABLE expenses (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL,
                paid_by INTEGER NULL,
                financial_period_id INTEGER NULL,
                category VARCHAR(50) NOT NULL DEFAULT "other",
                description VARCHAR(255) NOT NULL,
                amount DECIMAL(10,2) NOT NULL CHECK (amount > 0),
                expense_date DATE NOT NULL,
                status TEXT NOT NULL DEFAULT "active",
                created_by INTEGER NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_by INTEGER NULL,
                updated_at DATETIME NULL,
                reversed_by INTEGER NULL,
                reversed_at DATETIME NULL,
                reversal_reason VARCHAR(255) NULL,
                FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
                FOREIGN KEY (paid_by) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id) ON DELETE SET NULL,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            )'
        );
        $pdo->exec(
            'CREATE TABLE group_deposits (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                financial_period_id INTEGER NULL,
                amount DECIMAL(10,2) NOT NULL CHECK (amount > 0),
                payment_method VARCHAR(50) NULL,
                note VARCHAR(255) NULL,
                deposit_date DATE NOT NULL,
                status TEXT NOT NULL DEFAULT "active",
                created_by INTEGER NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_by INTEGER NULL,
                updated_at DATETIME NULL,
                reversed_by INTEGER NULL,
                reversed_at DATETIME NULL,
                reversal_reason VARCHAR(255) NULL,
                FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id) ON DELETE SET NULL,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            )'
        );
        $pdo->exec(
            'CREATE TABLE expense_splits (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                expense_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                amount DECIMAL(10,2) NOT NULL CHECK (amount > 0),
                UNIQUE (expense_id, user_id),
                FOREIGN KEY (expense_id) REFERENCES expenses(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
            )'
        );
        $pdo->exec(
            'CREATE TABLE settlements (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL,
                paid_by INTEGER NOT NULL,
                paid_to INTEGER NOT NULL,
                amount DECIMAL(10,2) NOT NULL CHECK (amount > 0),
                settlement_date DATE NOT NULL,
                created_by INTEGER NOT NULL,
                status TEXT NOT NULL DEFAULT "confirmed",
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CHECK (paid_by != paid_to),
                FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
                FOREIGN KEY (paid_by) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (paid_to) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            )'
        );
        $pdo->exec('CREATE TABLE individual_expenses (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, financial_period_id INTEGER NULL, expense_type TEXT NOT NULL DEFAULT "extra_bill", description VARCHAR(255) NOT NULL, amount DECIMAL(10,2) NOT NULL CHECK (amount > 0), expense_date DATE NOT NULL, status TEXT NOT NULL DEFAULT "active", created_by INTEGER NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_by INTEGER NULL, updated_at DATETIME NULL, reversed_by INTEGER NULL, reversed_at DATETIME NULL, reversal_reason VARCHAR(255) NULL, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE, FOREIGN KEY (user_id) REFERENCES users(id), FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id) ON DELETE SET NULL)');
        $pdo->exec('CREATE TABLE membership_history (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, role TEXT NOT NULL DEFAULT "member", effective_from DATE NOT NULL, effective_to DATE NULL, added_by INTEGER NULL, removed_by INTEGER NULL, note VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, actor_user_id INTEGER NOT NULL, entity_type VARCHAR(40) NOT NULL, entity_id INTEGER NOT NULL, action VARCHAR(40) NOT NULL, target_user_id INTEGER NULL, before_state TEXT NULL, after_state TEXT NULL, reason VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, group_id INTEGER NOT NULL, notification_type VARCHAR(50) NOT NULL, title VARCHAR(140) NOT NULL, message VARCHAR(500) NOT NULL, related_entity_type VARCHAR(40) NULL, related_entity_id INTEGER NULL, is_read INTEGER NOT NULL DEFAULT 0, read_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');

        return $pdo;
    }

    private function createUser(PDO $pdo, string $name, string $email): int
    {
        return (new User($pdo))->create($name, $email, password_hash('Secret123', PASSWORD_DEFAULT));
    }

    private function makeServices(PDO $pdo): array
    {
        $groups = new Group($pdo);
        $members = new GroupMember($pdo);
        $users = new User($pdo);
        $groupService = new GroupService($groups, $members, $users);
        $expenses = new Expense($pdo);
        $splits = new ExpenseSplit($pdo);
        $settlements = new Settlement($pdo);

        $expenseService = new ExpenseService($expenses, $splits, $members, $groupService, new SplitService());
        $balanceService = new BalanceService($pdo, $groupService, $members);
        $settlementService = new SettlementService($settlements, $groups, $members, $groupService, $balanceService);
        $exportService = new ExportService($groupService, $expenses, $splits, $settlements);

        return [$groupService, $expenseService, $settlementService, $exportService];
    }

    /** @return array<int, array<int, string>> */
    private function parseCsv(string $csvContent): array
    {
        $clean = str_starts_with($csvContent, "\xEF\xBB\xBF")
            ? substr($csvContent, 3)
            : $csvContent;

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $clean);
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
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

    private function assertThrowsStatus(int $expectedStatus, callable $fn, string $message): void
    {
        try {
            $fn();
        } catch (HttpException $e) {
            $this->assertSame($expectedStatus, $e->getStatus(), $message);
            return;
        }

        throw new RuntimeException($message . ' (no HttpException thrown)');
    }

    private function testAuthorizedExportContainsExpensesSettlementsAndNoPrivateData(PDO $pdo): void
    {
        $alice = $this->createUser($pdo, 'Alice Johnson', 'alice@example.com');
        $bob = $this->createUser($pdo, 'Bob Smith', 'bob@example.com');
        [$gs, $es, $ss, $ex] = $this->makeServices($pdo);

        $gid = (int) $gs->create($alice, ['name' => 'Apartment 4B', 'currency_code' => 'USD', 'start_date' => '2026-11-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-11-01');

        $es->create($gid, $alice, [
            'description'  => 'Groceries',
            'amount'       => '50.00',
            'expense_date' => '2026-11-20',
            'paid_by'      => (string) $alice,
            'participants' => [(string) $alice, (string) $bob],
        ]);
        $ss->record($gid, $alice, [
            'paid_by'         => (string) $bob,
            'paid_to'         => (string) $alice,
            'amount'          => '15.00',
            'settlement_date' => '2026-11-28',
        ]);

        $out = $ex->buildGroupCsv($gid, $bob, '2026-11-30');
        $this->assertSame('splitmate-apartment-4b-2026-11-30.csv', $out['filename'], 'Useful filename with slug and date');
        $this->assertSame(2, $out['row_count'], '1 expense + 1 settlement exported');
        $this->assertTrue(str_starts_with($out['content'], "\xEF\xBB\xBF"), 'Includes UTF-8 BOM for Excel');
        $this->assertTrue(!str_contains($out['content'], 'alice@example.com'), 'Must not leak user email');
        $this->assertTrue(!str_contains($out['content'], '$2y$'), 'Must not leak password hashes');

        $rows = $this->parseCsv($out['content']);
        $this->assertSame(3, count($rows), 'Header + 2 rows');
        $this->assertSame('Type', $rows[0][0], 'Header row starts with Type');
        $this->assertSame('Settlement', $rows[1][0], 'Newest record (2026-11-28 settlement) first');
        $this->assertSame('15.00', $rows[1][3], 'Settlement amount unprefixed');
        $this->assertSame('Confirmed', $rows[1][7], 'Settlement status shown');
        $this->assertSame('Expense', $rows[2][0], 'Expense row second');
        $this->assertSame('50.00', $rows[2][3], 'Expense amount exact decimal');
        $this->assertSame('Alice Johnson: 25.00; Bob Smith: 25.00', $rows[2][7], 'Per-person share breakdown included');
    }

    private function testEmptyGroupExportsValidHeaderOnlyCsv(PDO $pdo): void
    {
        $alice = $this->createUser($pdo, 'Alice Johnson', 'alice@example.com');
        [$gs, , , $ex] = $this->makeServices($pdo);
        $gid = (int) $gs->create($alice, ['name' => 'Empty Trip', 'currency_code' => 'EUR'])['group_id'];

        $out = $ex->buildGroupCsv($gid, $alice, '2026-11-30');
        $this->assertSame(0, $out['row_count'], 'Empty group has 0 data rows');
        $rows = $this->parseCsv($out['content']);
        $this->assertSame(1, count($rows), 'Header row is still emitted');
        $this->assertSame('Type', $rows[0][0], 'Valid CSV headers present');
    }

    private function testSpecialCharactersCommasQuotesAndUnicodeRoundTripCleanly(PDO $pdo): void
    {
        $alice = $this->createUser($pdo, 'Alice "A-J"', 'alice@example.com');
        $bob = $this->createUser($pdo, 'Bob, Jr.', 'bob@example.com');
        [$gs, $es, , $ex] = $this->makeServices($pdo);

        $gid = (int) $gs->create($alice, ['name' => 'Cafe & Pizza', 'currency_code' => 'BDT', 'start_date' => '2026-11-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-11-01');

        $trickyDesc = "24\" Pizza, drinks & tips\nLine 2 \\ receipt — Café ৳500";
        $es->create($gid, $alice, [
            'description'  => $trickyDesc,
            'amount'       => '500.00',
            'expense_date' => '2026-11-29',
            'paid_by'      => (string) $alice,
            'participants' => [(string) $alice, (string) $bob],
        ]);

        $out = $ex->buildGroupCsv($gid, $alice, '2026-11-30');
        $rows = $this->parseCsv($out['content']);

        $this->assertSame(2, count($rows), 'Multiline/quoted field stays on 1 logical CSV record');
        $this->assertSame($trickyDesc, $rows[1][2], 'Commas, quotes, backslashes, newlines, and Unicode round-trip cleanly');
        $this->assertSame('Alice "A-J"', $rows[1][5], 'Quotes in payer name round-trip cleanly');
        $this->assertSame('Alice "A-J", Bob, Jr.', $rows[1][6], 'Commas in participant names round-trip cleanly');
    }

    private function testFormulaInjectionPayloadsAreNeutralized(PDO $pdo): void
    {
        $payloads = [
            '=CMD|\'/C calc\'!A0',
            '+1+1',
            '-2+3',
            '@SUM(A1:A2)',
            "\t=1+1",
            "\r=1+1",
            ' =HYPERLINK("http://evil.example","Click")',
        ];

        foreach ($payloads as $payload) {
            $safe = Csv::sanitizeCell($payload);
            $this->assertTrue(str_starts_with($safe, "'"), 'Formula trigger must be prefixed with single quote: ' . $payload);
        }

        // Verify end-to-end through ExportService with a formula-like description
        $alice = $this->createUser($pdo, 'Alice', 'alice@example.com');
        [$gs, $es, , $ex] = $this->makeServices($pdo);
        $gid = (int) $gs->create($alice, ['name' => 'Security Test', 'currency_code' => 'USD', 'start_date' => '2026-11-01'])['group_id'];

        $es->create($gid, $alice, [
            'description'  => '=SUM(1,2)',
            'amount'       => '10.00',
            'expense_date' => '2026-11-30',
            'paid_by'      => (string) $alice,
            'participants' => [(string) $alice],
        ]);

        $out = $ex->buildGroupCsv($gid, $alice, '2026-11-30');
        $rows = $this->parseCsv($out['content']);
        $this->assertSame("'=SUM(1,2)", $rows[1][2], 'Dangerous description cell is neutralized in exported CSV');
        $this->assertSame('10.00', $rows[1][3], 'Numeric Amount column remains unprefixed for spreadsheet math');
    }

    private function testSafeFilenameSanitization(PDO $pdo): void
    {
        $filename = Csv::safeFilename("My / Evil\\Group: *2026*?\r\n", '2026-11-30');
        $this->assertSame('splitmate-my-evil-group-2026-2026-11-30.csv', $filename, 'Unsafe filename characters stripped');
        $this->assertSame('splitmate-group-2026-11-30.csv', Csv::safeFilename('!!!', '2026-11-30'), 'Fallback slug when no alphanumerics');
    }

    private function testUnauthorizedAndInvalidGroupExportRejected(PDO $pdo): void
    {
        $alice = $this->createUser($pdo, 'Alice', 'alice@example.com');
        $bob = $this->createUser($pdo, 'Bob', 'bob@example.com');
        $eve = $this->createUser($pdo, 'Eve', 'eve@example.com');
        [$gs, , , $ex] = $this->makeServices($pdo);

        $gid = (int) $gs->create($alice, ['name' => 'Private Group', 'currency_code' => 'USD'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com');
        $gs->leave($gid, $bob);

        $this->assertThrowsStatus(403, fn () => $ex->buildGroupCsv($gid, $eve), 'Non-member export returns 403');
        $this->assertThrowsStatus(403, fn () => $ex->buildGroupCsv($gid, $bob), 'Former member who left returns 403');
        $this->assertThrowsStatus(404, fn () => $ex->buildGroupCsv(9999, $alice), 'Missing group returns 404');

        Auth::login($alice);
        $controller = new ExportController($ex);
        $this->assertThrowsStatus(
            404,
            fn () => $controller->groupCsv(new Request('GET', '/groups/abc/export', '', [], [], []), 'abc'),
            'Non-numeric group ID in URL returns 404'
        );
    }
}

exit((new ExportTestRunner())->run());
