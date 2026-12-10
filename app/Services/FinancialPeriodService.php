<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Helpers\Money;
use App\Helpers\Validator;
use App\Models\AuditLog;
use App\Models\FinancialPeriod;
use App\Models\Group;
use App\Models\GroupDeposit;
use App\Models\IndividualExpense;
use App\Models\MembershipHistory;
use DateTimeImmutable;
use PDO;

/**
 * Manages group financial cycles (months/periods), period reports, and publish notifications.
 */
final class FinancialPeriodService
{
    private FinancialPeriod $periods;
    private Group $groups;
    private GroupService $groupService;
    private MembershipHistory $history;
    private GroupDeposit $deposits;
    private IndividualExpense $individualExpenses;
    private AuditService $audit;
    private NotificationService $notifications;
    private ?PDO $pdo;

    public function __construct(
        ?FinancialPeriod $periods = null,
        ?Group $groups = null,
        ?GroupService $groupService = null,
        ?MembershipHistory $history = null,
        ?GroupDeposit $deposits = null,
        ?IndividualExpense $individualExpenses = null,
        ?AuditService $audit = null,
        ?NotificationService $notifications = null,
        ?PDO $pdo = null
    ) {
        $this->periods = $periods ?? new FinancialPeriod($pdo);
        $this->groups = $groups ?? new Group($pdo);
        $this->groupService = $groupService ?? new GroupService($this->groups, null, null, $this->history ?? null);
        $this->history = $history ?? new MembershipHistory($pdo);
        $this->deposits = $deposits ?? new GroupDeposit($pdo);
        $this->individualExpenses = $individualExpenses ?? new IndividualExpense($pdo);
        $this->audit = $audit ?? new AuditService(null, $this->groupService);
        $this->notifications = $notifications ?? new NotificationService();
        $this->pdo = $pdo;
    }

    private function db(): PDO
    {
        return $this->pdo ??= Database::connection();
    }

    /**
     * Resolve or auto-create a writable YYYY-MM period for a transaction date.
     * Enforces active group and open period constraints.
     *
     * @return array<string, mixed>
     */
    public function resolveOpenPeriodForDate(int $groupId, string $date, int $actorId): array
    {
        $group = $this->groups->findById($groupId);
        if ($group === null) {
            throw new HttpException(404, 'This group could not be found.');
        }

        if (($group['status'] ?? Group::STATUS_ACTIVE) === Group::STATUS_CLOSED) {
            throw new HttpException(409, 'This group is closed. Reopen it before recording financial changes.');
        }

        $period = $this->periods->findOrCreateForDate($groupId, $date, $actorId, true);
        if (($period['status'] ?? FinancialPeriod::STATUS_OPEN) === FinancialPeriod::STATUS_CLOSED) {
            throw new HttpException(
                409,
                sprintf('The financial period "%s" is closed. Reopen it before recording changes for %s.', $period['label'], $date)
            );
        }

        return $period;
    }

    /**
     * List all financial periods for a group with exact integer-cent totals per period.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listSummariesForGroup(int $groupId, int $userId): array
    {
        $this->groupService->requireMember($groupId, $userId);
        $periodRows = $this->periods->listForGroup($groupId);

        if ($periodRows === []) {
            return [];
        }

        $depositsByPeriod = $this->sumActiveByPeriod('group_deposits', $groupId);
        $poolExpensesByPeriod = $this->sumActiveByPeriod('expenses', $groupId, 'AND paid_by IS NULL');
        $allExpensesByPeriod = $this->sumActiveByPeriod('expenses', $groupId);
        $individualByPeriod = $this->sumActiveByPeriod('individual_expenses', $groupId);

        return array_map(static function (array $period) use (
            $depositsByPeriod,
            $poolExpensesByPeriod,
            $allExpensesByPeriod,
            $individualByPeriod
        ): array {
            $pid = (int) $period['id'];
            $depositsCents = $depositsByPeriod[$pid] ?? 0;
            $poolExpensesCents = $poolExpensesByPeriod[$pid] ?? 0;
            $allExpensesCents = $allExpensesByPeriod[$pid] ?? 0;
            $individualCents = $individualByPeriod[$pid] ?? 0;

            $period['total_deposits_cents'] = $depositsCents;
            $period['total_group_expenses_cents'] = $allExpensesCents;
            $period['total_pool_expenses_cents'] = $poolExpensesCents;
            $period['total_individual_expenses_cents'] = $individualCents;
            $period['net_balance_cents'] = $depositsCents - $allExpensesCents;

            return $period;
        }, $periodRows);
    }

    /**
     * Create a monthly period row explicitly by YYYY-MM key (admin-only).
     *
     * @return array{success: bool, message: string, errors?: array<string, string>, status?: int, period?: array<string, mixed>}
     */
    public function createPeriod(int $groupId, int $actorId, string $periodKey): array
    {
        $context = $this->groupService->requireAdmin($groupId, $actorId);
        if (($context['group']['status'] ?? Group::STATUS_ACTIVE) === Group::STATUS_CLOSED) {
            return ['success' => false, 'message' => 'This group is closed. Reopen it before adding periods.', 'status' => 409];
        }

        $periodKey = trim($periodKey);
        if ($err = Validator::validateMonthKey($periodKey)) {
            return ['success' => false, 'message' => $err, 'errors' => ['period_key' => $err], 'status' => 422];
        }

        $existing = $this->periods->findByGroupAndKey($groupId, $periodKey);
        if ($existing !== null) {
            return [
                'success' => false,
                'message' => 'A financial period already exists for ' . $existing['label'] . '.',
                'errors'  => ['period_key' => 'This month already has a financial period.'],
                'status'  => 409,
            ];
        }

        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $periodKey . '-01');
        if ($dt === false) {
            return ['success' => false, 'message' => 'Invalid month.', 'errors' => ['period_key' => 'Invalid month.'], 'status' => 422];
        }

        $period = Database::transaction(function () use ($groupId, $periodKey, $dt, $actorId): array {
            $id = $this->periods->create(
                $groupId,
                $periodKey,
                $dt->format('F Y'),
                $dt->format('Y-m-01'),
                $dt->format('Y-m-t'),
                $actorId
            );
            $created = $this->periods->findById($id) ?? [];
            $this->audit->recordCreate(
                $groupId,
                $actorId,
                AuditLog::ENTITY_PERIOD,
                $id,
                ['period_key' => $periodKey, 'label' => $dt->format('F Y')]
            );

            return $created;
        });

        return [
            'success' => true,
            'message' => 'Financial period ' . ($period['label'] ?? $periodKey) . ' created.',
            'period'  => $period,
        ];
    }

    /**
     * Detailed monthly/period financial report (accessible to any active group member).
     *
     * @return array<string, mixed>
     */
    public function report(int $groupId, int $userId, int $periodId): array
    {
        $context = $this->groupService->requireMember($groupId, $userId);
        $isAdmin = ($context['membership']['role'] ?? 'member') === 'admin';
        $period = $this->periods->findById($periodId);

        if ($period === null || (int) $period['group_id'] !== $groupId) {
            throw new HttpException(404, 'Financial period not found.');
        }

        $depositItems = $this->deposits->listForGroup($groupId, 200, false, $periodId);
        $expenseItems = $this->periodExpenses($groupId, $periodId);
        $individualItems = $this->individualExpenses->listForGroup(
            $groupId,
            $isAdmin ? null : $userId,
            $periodId,
            false,
            200
        );

        $depositTotalsByUser = $this->deposits->memberTotalsForGroup($groupId, $periodId);
        $individualTotalsByUser = $this->individualExpenses->memberTotalsForGroup($groupId, $periodId);

        $totalDepositsCents = array_sum($depositTotalsByUser);
        $totalGroupExpensesCents = 0;
        foreach ($expenseItems as $exp) {
            $totalGroupExpensesCents += Money::fromDecimalString((string) $exp['amount']);
        }
        $totalIndividualCents = $isAdmin
            ? array_sum($individualTotalsByUser)
            : ($individualTotalsByUser[$userId] ?? 0);

        $memberRows = $this->buildPeriodMemberRows(
            $groupId,
            (string) $period['start_date'],
            (string) $period['end_date'],
            $depositTotalsByUser,
            $individualTotalsByUser,
            $isAdmin,
            $userId
        );

        return [
            'group'      => $context['group'],
            'is_admin'   => $context['membership']['role'] === 'admin',
            'period'     => $period,
            'summary'    => [
                'total_deposits_cents'            => $totalDepositsCents,
                'total_group_expenses_cents'      => $totalGroupExpensesCents,
                'total_individual_expenses_cents' => $totalIndividualCents,
                'net_balance_cents'               => $totalDepositsCents - $totalGroupExpensesCents,
            ],
            'members'             => $memberRows,
            'deposits'            => $depositItems,
            'expenses'            => $expenseItems,
            'individual_expenses' => $individualItems,
        ];
    }

    /** @return array{success: bool, message: string, status?: int} */
    public function publishReport(int $groupId, int $actorId, int $periodId): array
    {
        $context = $this->groupService->requireAdmin($groupId, $actorId);
        $period = $this->periods->findById($periodId);

        if ($period === null || (int) $period['group_id'] !== $groupId) {
            throw new HttpException(404, 'Financial period not found.');
        }

        Database::transaction(function () use ($groupId, $actorId, $periodId, $period, $context): void {
            $this->periods->markPublished($periodId, $actorId);
            $this->audit->recordLifecycle(
                $groupId,
                $actorId,
                AuditLog::ENTITY_PERIOD,
                $periodId,
                AuditLog::ACTION_PUBLISH_REPORT,
                ['published_at' => $period['published_at']],
                ['published_by' => $actorId, 'period_key' => $period['period_key']]
            );
            $this->notifications->notifyMonthlyReportPublished(
                $groupId,
                (string) $context['group']['name'],
                $periodId,
                (string) $period['label'],
                $actorId
            );
        });

        return ['success' => true, 'message' => $period['label'] . ' report published and members notified.'];
    }

    /** @return array{success: bool, message: string, status?: int} */
    public function closePeriod(int $groupId, int $actorId, int $periodId): array
    {
        $this->groupService->requireAdmin($groupId, $actorId);
        $period = $this->periods->findById($periodId);

        if ($period === null || (int) $period['group_id'] !== $groupId) {
            throw new HttpException(404, 'Financial period not found.');
        }

        if (($period['status'] ?? FinancialPeriod::STATUS_OPEN) === FinancialPeriod::STATUS_CLOSED) {
            return ['success' => false, 'message' => 'This financial period is already closed.', 'status' => 409];
        }

        Database::transaction(function () use ($groupId, $actorId, $periodId, $period): void {
            $this->periods->close($periodId, $actorId);
            $this->audit->recordLifecycle(
                $groupId,
                $actorId,
                AuditLog::ENTITY_PERIOD,
                $periodId,
                AuditLog::ACTION_CLOSE,
                ['status' => 'open'],
                ['status' => 'closed']
            );
        });

        return ['success' => true, 'message' => $period['label'] . ' closed. Transactions for this month are now locked.'];
    }

    /** @return array{success: bool, message: string, status?: int} */
    public function reopenPeriod(int $groupId, int $actorId, int $periodId): array
    {
        $this->groupService->requireAdmin($groupId, $actorId);
        $period = $this->periods->findById($periodId);

        if ($period === null || (int) $period['group_id'] !== $groupId) {
            throw new HttpException(404, 'Financial period not found.');
        }

        if (($period['status'] ?? FinancialPeriod::STATUS_OPEN) === FinancialPeriod::STATUS_OPEN) {
            return ['success' => false, 'message' => 'This financial period is already open.', 'status' => 409];
        }

        Database::transaction(function () use ($groupId, $actorId, $periodId, $period): void {
            $this->periods->reopen($periodId);
            $this->audit->recordLifecycle(
                $groupId,
                $actorId,
                AuditLog::ENTITY_PERIOD,
                $periodId,
                AuditLog::ACTION_REOPEN,
                ['status' => 'closed'],
                ['status' => 'open']
            );
        });

        return ['success' => true, 'message' => $period['label'] . ' reopened for updates.'];
    }

    /** @return array<int, int> Map of period_id => exact cents */
    private function sumActiveByPeriod(string $table, int $groupId, string $extraWhere = ''): array
    {
        $stmt = $this->db()->prepare(
            "SELECT financial_period_id, amount
             FROM {$table}
             WHERE group_id = :group_id
               AND status = 'active'
               AND financial_period_id IS NOT NULL {$extraWhere}"
        );
        $stmt->execute(['group_id' => $groupId]);

        $totals = [];
        foreach ($stmt->fetchAll() as $row) {
            $pid = (int) $row['financial_period_id'];
            $totals[$pid] = ($totals[$pid] ?? 0) + Money::fromDecimalString((string) $row['amount']);
        }

        return $totals;
    }

    /** @return array<int, array<string, mixed>> */
    private function periodExpenses(int $groupId, int $periodId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT e.id, e.paid_by, e.category, e.description, e.amount, e.expense_date,
                    COALESCE(payer.full_name, 'Group Balance') AS paid_by_name
             FROM expenses e
             LEFT JOIN users payer ON payer.id = e.paid_by
             WHERE e.group_id = :group_id
               AND e.financial_period_id = :period_id
               AND e.status = 'active'
             ORDER BY e.expense_date DESC, e.id DESC"
        );
        $stmt->execute(['group_id' => $groupId, 'period_id' => $periodId]);

        return $stmt->fetchAll();
    }

    /**
     * Combine membership stint overlap with member deposits & individual charges for clear partial-month reporting.
     *
     * @param array<int, int> $depositTotalsByUser
     * @param array<int, int> $individualTotalsByUser
     * @return array<int, array<string, mixed>>
     */
    private function buildPeriodMemberRows(
        int $groupId,
        string $periodStart,
        string $periodEnd,
        array $depositTotalsByUser,
        array $individualTotalsByUser,
        bool $isAdmin = true,
        int $viewerId = 0
    ): array {
        $stmt = $this->db()->prepare(
            'SELECT u.id AS user_id, u.full_name, u.email,
                    MIN(mh.effective_from) AS first_from,
                    MAX(COALESCE(mh.effective_to, :end_sentinel)) AS last_to
             FROM membership_history mh
             INNER JOIN users u ON u.id = mh.user_id
             WHERE mh.group_id = :group_id
               AND mh.effective_from <= :p_end
               AND (mh.effective_to IS NULL OR mh.effective_to >= :p_start)
             GROUP BY u.id, u.full_name, u.email
             ORDER BY u.full_name ASC'
        );
        $stmt->execute([
            'end_sentinel' => $periodEnd,
            'group_id'     => $groupId,
            'p_end'        => $periodEnd,
            'p_start'      => $periodStart,
        ]);

        $rows = [];
        $seen = [];
        foreach ($stmt->fetchAll() as $row) {
            $uid = (int) $row['user_id'];
            $seen[$uid] = true;
            $firstFrom = (string) $row['first_from'];
            $lastTo = (string) $row['last_to'];
            $isPartial = ($firstFrom > $periodStart) || ($lastTo < $periodEnd);
            $canSeeInd = $isAdmin || $uid === $viewerId;

            $rows[] = [
                'user_id'                  => $uid,
                'full_name'                => (string) $row['full_name'],
                'email'                    => (string) $row['email'],
                'effective_from'           => $firstFrom,
                'effective_to'             => $lastTo < $periodEnd ? $lastTo : null,
                'is_partial_month'         => $isPartial,
                'total_deposit_cents'      => $depositTotalsByUser[$uid] ?? 0,
                'individual_charges_cents' => $canSeeInd ? ($individualTotalsByUser[$uid] ?? 0) : null,
            ];
        }

        // Include any user with financial entries during the period even if outside recorded stint
        $extraIds = array_unique(array_merge(array_keys($depositTotalsByUser), array_keys($individualTotalsByUser)));
        foreach ($extraIds as $uid) {
            if (isset($seen[$uid])) {
                continue;
            }
            $uStmt = $this->db()->prepare('SELECT id, full_name, email FROM users WHERE id = :id LIMIT 1');
            $uStmt->execute(['id' => $uid]);
            $uRow = $uStmt->fetch();
            if ($uRow === false) {
                continue;
            }
            $canSeeInd = $isAdmin || $uid === $viewerId;
            $rows[] = [
                'user_id'                  => $uid,
                'full_name'                => (string) $uRow['full_name'],
                'email'                    => (string) $uRow['email'],
                'effective_from'           => $periodStart,
                'effective_to'             => null,
                'is_partial_month'         => false,
                'total_deposit_cents'      => $depositTotalsByUser[$uid] ?? 0,
                'individual_charges_cents' => $canSeeInd ? ($individualTotalsByUser[$uid] ?? 0) : null,
            ];
        }

        return $rows;
    }
}
