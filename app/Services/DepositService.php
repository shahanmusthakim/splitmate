<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Helpers\Money;
use App\Helpers\Validator;
use App\Models\AuditLog;
use App\Models\Group;
use App\Models\GroupDeposit;
use App\Models\GroupMember;

/**
 * Manages admin-recorded member deposits into each group's shared pool balance.
 *
 * Security & correctness invariants:
 *  - Viewing pool balance & deposit history: any active group member.
 *  - Recording, editing, or reversing deposits: Group Admin ONLY (403 for members).
 *  - Target member must be an active member of the target group.
 *  - Reducing or reversing a deposit is rejected if it would overdraw Group Balance.
 *  - Preserves deposit & audit history via soft-reversal and triggers notifications.
 */
final class DepositService
{
    private GroupDeposit $deposits;
    private Group $groups;
    private GroupMember $members;
    private GroupService $groupService;
    private FinancialPeriodService $periods;
    private AuditService $audit;
    private NotificationService $notifications;

    public function __construct(
        ?GroupDeposit $deposits = null,
        ?Group $groups = null,
        ?GroupMember $members = null,
        ?GroupService $groupService = null,
        ?FinancialPeriodService $periods = null,
        ?AuditService $audit = null,
        ?NotificationService $notifications = null
    ) {
        $this->deposits = $deposits ?? new GroupDeposit();
        $this->groups = $groups ?? new Group();
        $this->members = $members ?? new GroupMember();
        $this->groupService = $groupService ?? new GroupService($this->groups, $this->members);
        $this->periods = $periods ?? new FinancialPeriodService(null, $this->groups, $this->groupService, null, $this->deposits);
        $this->audit = $audit ?? new AuditService(null, $this->groupService);
        $this->notifications = $notifications ?? new NotificationService(null, $this->members);
    }

    /**
     * List deposits and pool summary for a group (any active member).
     *
     * @return array{items: array<int, array<string, mixed>>, summary: array{total_deposits_cents: int, total_pool_expenses_cents: int, available_cents: int}}
     */
    public function forGroup(int $groupId, int $actorId, bool $includeReversed = false, ?int $periodId = null): array
    {
        $context = $this->groupService->requireMember($groupId, $actorId);
        $isAdmin = $context['membership']['role'] === GroupMember::ROLE_ADMIN;

        $items = $this->deposits->listForGroup($groupId, 100, $isAdmin && $includeReversed, $periodId);
        foreach ($items as &$item) {
            $item['amount_cents'] = Money::fromDecimalString((string) $item['amount']);
        }
        unset($item);

        return [
            'items'   => $items,
            'summary' => $this->deposits->poolSummary($groupId),
        ];
    }

    /** @return array{group: array<string, mixed>, deposit: array<string, mixed>, members: array<int, array<string, mixed>>} */
    public function getForEdit(int $groupId, int $depositId, int $actorId): array
    {
        $context = $this->groupService->requireAdmin($groupId, $actorId);
        if ($this->groupService->isClosed($context['group'])) {
            throw new HttpException(409, 'This group is closed. Reopen it before editing deposits.');
        }

        $deposit = $this->deposits->findById($depositId);
        if ($deposit === null || (int) $deposit['group_id'] !== $groupId) {
            throw new HttpException(404, 'This deposit record could not be found.');
        }

        if (($deposit['status'] ?? GroupDeposit::STATUS_ACTIVE) === GroupDeposit::STATUS_REVERSED) {
            throw new HttpException(409, 'Reversed deposits cannot be edited.');
        }

        return [
            'group'   => $context['group'],
            'deposit' => $deposit,
            'members' => $this->members->activeMembers($groupId),
        ];
    }

    /**
     * Record a member deposit into the group balance (Group Admin ONLY).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(int $groupId, int $actorId, array $input): array
    {
        $context = $this->groupService->requireAdmin($groupId, $actorId);
        if ($this->groupService->isClosed($context['group'])) {
            return self::fail('This group is closed. Reopen it before recording deposits.', [], 409);
        }

        $currency = (string) ($context['group']['currency_code'] ?? 'USD');
        $groupName = (string) ($context['group']['name'] ?? 'Group');

        $validated = Validator::validateDeposit($input);
        $errors = $validated['errors'];
        $targetUserId = $validated['user_id'] ?? 0;

        if (!isset($errors['user_id'])) {
            $membership = $this->members->find($groupId, $targetUserId);
            if ($membership === null || $membership['status'] !== 'active') {
                $errors['user_id'] = 'Deposits can only be recorded for active members of this group.';
            }
        }

        if ($errors !== []) {
            return self::fail('Please fix the highlighted errors below.', $errors);
        }

        $amountCents = (int) $validated['amount_cents'];
        $amountDecimal = Money::toDecimal($amountCents);
        $depositDate = $validated['deposit_date'];
        $paymentMethod = $validated['payment_method'];
        $note = $validated['note'];

        $tx = Database::transaction(function () use (
            $groupId,
            $targetUserId,
            $amountCents,
            $amountDecimal,
            $paymentMethod,
            $note,
            $depositDate,
            $actorId,
            $groupName,
            $currency
        ): array {
            $this->groups->lockRow($groupId);
            $period = $this->periods->resolveOpenPeriodForDate($groupId, $depositDate, $actorId);
            $periodId = (int) $period['id'];

            $depositId = $this->deposits->create(
                $groupId,
                $targetUserId,
                $amountDecimal,
                $note,
                $depositDate,
                $actorId,
                $periodId,
                $paymentMethod
            );

            $this->audit->recordCreate(
                $groupId,
                $actorId,
                AuditLog::ENTITY_DEPOSIT,
                $depositId,
                [
                    'user_id'             => $targetUserId,
                    'financial_period_id' => $periodId,
                    'amount'              => $amountDecimal,
                    'payment_method'      => $paymentMethod,
                    'note'                => $note,
                    'deposit_date'        => $depositDate,
                ],
                $targetUserId
            );

            $this->notifications->notifyDepositChanged(
                $groupId,
                $groupName,
                $currency,
                $targetUserId,
                $depositId,
                'created',
                $amountCents,
                $depositDate
            );

            return [
                'deposit_id' => $depositId,
                'summary'    => $this->deposits->poolSummary($groupId),
            ];
        });

        return self::ok('Deposit of ' . Money::format($amountCents, $currency) . ' added to Group Balance.', [
            'deposit_id'         => $tx['deposit_id'],
            'pool_balance_cents' => $tx['summary']['available_cents'],
        ]);
    }

    /**
     * Edit an active deposit while preserving pool solvency, audit trail, and notifications (Group Admin ONLY).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(int $groupId, int $depositId, int $actorId, array $input): array
    {
        $context = $this->groupService->requireAdmin($groupId, $actorId);
        if ($this->groupService->isClosed($context['group'])) {
            return self::fail('This group is closed. Reopen it before editing deposits.', [], 409);
        }

        $currency = (string) ($context['group']['currency_code'] ?? 'USD');
        $groupName = (string) ($context['group']['name'] ?? 'Group');

        $existing = $this->deposits->findById($depositId);
        if ($existing === null || (int) $existing['group_id'] !== $groupId) {
            throw new HttpException(404, 'This deposit record could not be found.');
        }

        if (($existing['status'] ?? GroupDeposit::STATUS_ACTIVE) === GroupDeposit::STATUS_REVERSED) {
            return self::fail('Reversed deposits cannot be edited.', [], 409);
        }

        $validated = Validator::validateDeposit($input);
        $errors = $validated['errors'];
        $targetUserId = $validated['user_id'] ?? 0;

        if (!isset($errors['user_id'])) {
            $membership = $this->members->find($groupId, $targetUserId);
            if ($membership === null || $membership['status'] !== 'active') {
                $errors['user_id'] = 'Deposits can only be recorded for active members of this group.';
            }
        }

        if ($errors !== []) {
            return self::fail('Please fix the highlighted errors below.', $errors);
        }

        $newAmountCents = (int) $validated['amount_cents'];
        $newAmountDecimal = Money::toDecimal($newAmountCents);
        $depositDate = $validated['deposit_date'];
        $paymentMethod = $validated['payment_method'];
        $note = $validated['note'];

        return Database::transaction(function () use (
            $groupId,
            $depositId,
            $actorId,
            $targetUserId,
            $newAmountCents,
            $newAmountDecimal,
            $depositDate,
            $paymentMethod,
            $note,
            $groupName,
            $currency
        ): array {
            $this->groups->lockRow($groupId);
            $locked = $this->deposits->findById($depositId, true);
            if ($locked === null || ($locked['status'] ?? 'active') === 'reversed') {
                throw new HttpException(409, 'This deposit has already been reversed.');
            }

            $oldAmountCents = Money::fromDecimalString((string) $locked['amount']);
            $summary = $this->deposits->poolSummary($groupId, null, true);
            $projectedAvailable = $summary['available_cents'] - $oldAmountCents + $newAmountCents;
            if ($projectedAvailable < 0) {
                $needed = Money::format(abs($projectedAvailable), $currency);
                return self::fail(
                    "Cannot lower this deposit because {$needed} of it has already been spent by group expenses.",
                    ['amount' => "Reducing this deposit would create a {$needed} pool deficit."]
                );
            }

            $period = $this->periods->resolveOpenPeriodForDate($groupId, $depositDate, $actorId);
            $periodId = (int) $period['id'];

            $this->deposits->update(
                $depositId,
                $targetUserId,
                $newAmountDecimal,
                $depositDate,
                $actorId,
                $periodId,
                $paymentMethod,
                $note
            );

            $this->audit->recordUpdate(
                $groupId,
                $actorId,
                AuditLog::ENTITY_DEPOSIT,
                $depositId,
                [
                    'user_id'             => (int) $locked['user_id'],
                    'financial_period_id' => $locked['financial_period_id'],
                    'amount'              => $locked['amount'],
                    'payment_method'      => $locked['payment_method'],
                    'note'                => $locked['note'],
                    'deposit_date'        => $locked['deposit_date'],
                ],
                [
                    'user_id'             => $targetUserId,
                    'financial_period_id' => $periodId,
                    'amount'              => $newAmountDecimal,
                    'payment_method'      => $paymentMethod,
                    'note'                => $note,
                    'deposit_date'        => $depositDate,
                ],
                $targetUserId
            );

            $this->notifications->notifyDepositChanged(
                $groupId,
                $groupName,
                $currency,
                $targetUserId,
                $depositId,
                'updated',
                $newAmountCents,
                $depositDate
            );

            if ((int) $locked['user_id'] !== $targetUserId) {
                $this->notifications->notifyDepositChanged(
                    $groupId,
                    $groupName,
                    $currency,
                    (int) $locked['user_id'],
                    $depositId,
                    'reversed',
                    $oldAmountCents,
                    (string) $locked['deposit_date']
                );
            }

            $updatedSummary = $this->deposits->poolSummary($groupId);

            return self::ok('Deposit updated and audit trail saved.', [
                'deposit_id'         => $depositId,
                'pool_balance_cents' => $updatedSummary['available_cents'],
            ]);
        });
    }

    /**
     * Soft-reverse a deposit if removing it does not overdraw already-spent Group Balance (Group Admin ONLY).
     *
     * @return array<string, mixed>
     */
    public function reverse(int $groupId, int $depositId, int $actorId, ?string $reason = null): array
    {
        $context = $this->groupService->requireAdmin($groupId, $actorId);
        if ($this->groupService->isClosed($context['group'])) {
            return self::fail('This group is closed. Reopen it before reversing deposits.', [], 409);
        }

        $currency = (string) ($context['group']['currency_code'] ?? 'USD');
        $groupName = (string) ($context['group']['name'] ?? 'Group');

        $deposit = $this->deposits->findById($depositId);
        if ($deposit === null || (int) $deposit['group_id'] !== $groupId) {
            throw new HttpException(404, 'This deposit record could not be found.');
        }

        if (($deposit['status'] ?? GroupDeposit::STATUS_ACTIVE) === GroupDeposit::STATUS_REVERSED) {
            return self::fail('This deposit has already been reversed.', [], 409);
        }

        $cleanReason = trim((string) ($reason ?? ''));
        $resolvedReason = $cleanReason !== '' ? mb_substr($cleanReason, 0, 255, 'UTF-8') : null;

        return Database::transaction(function () use (
            $groupId,
            $depositId,
            $actorId,
            $resolvedReason,
            $groupName,
            $currency
        ): array {
            $this->groups->lockRow($groupId);
            $locked = $this->deposits->findById($depositId, true);
            if ($locked === null || ($locked['status'] ?? 'active') === 'reversed') {
                throw new HttpException(409, 'This deposit has already been reversed.');
            }

            $depositCents = Money::fromDecimalString((string) $locked['amount']);
            $summary = $this->deposits->poolSummary($groupId, null, true);
            $afterCents = $summary['available_cents'] - $depositCents;
            if ($afterCents < 0) {
                $needed = Money::format(abs($afterCents), $currency);
                return self::fail(
                    "Cannot reverse this deposit because {$needed} of it has already been spent by group expenses."
                );
            }

            $this->deposits->reverse($depositId, $actorId, $resolvedReason);

            $targetUserId = (int) $locked['user_id'];
            $this->audit->recordReverse(
                $groupId,
                $actorId,
                AuditLog::ENTITY_DEPOSIT,
                $depositId,
                ['status' => 'active', 'amount' => $locked['amount']],
                ['status' => 'reversed'],
                $targetUserId,
                $resolvedReason
            );

            $this->notifications->notifyDepositChanged(
                $groupId,
                $groupName,
                $currency,
                $targetUserId,
                $depositId,
                'reversed',
                $depositCents,
                (string) $locked['deposit_date']
            );

            return self::ok('Deposit reversed and Group Balance updated.');
        });
    }

    /** Backwards-compatible alias delegating to non-destructive soft-reversal. */
    public function delete(int $groupId, int $depositId, int $actorId): array
    {
        return $this->reverse($groupId, $depositId, $actorId, 'Reversed by admin');
    }

    /** @param array<string, mixed> $extra */
    private static function ok(string $message, array $extra = []): array
    {
        return array_merge(['success' => true, 'message' => $message, 'errors' => [], 'status' => 200], $extra);
    }

    /** @param array<string, string> $errors */
    private static function fail(string $message, array $errors = [], int $status = 422): array
    {
        return ['success' => false, 'message' => $message, 'errors' => $errors, 'status' => $status];
    }
}
