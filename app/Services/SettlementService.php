<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Session;
use App\Helpers\Money;
use App\Helpers\Validator;
use App\Models\AuditLog;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Settlement;

/**
 * Validates and records debt settlements safely inside database transactions.
 *
 * Security & correctness invariants:
 *  - Group Admin ONLY can record settlements (regular members blocked with 403).
 *  - Closed groups are read-only and reject settlements (409).
 *  - Both sender and receiver must be active members of the target group.
 *  - Frontend-supplied balances are never trusted; outstanding debt is
 *    recalculated server-side inside a transaction with FOR UPDATE row locks.
 *  - Single-use submission tokens prevent accidental double-submission of the same payment.
 */
final class SettlementService
{
    public const TOKEN_SCOPE = 'settlement';

    private Settlement $settlements;
    private Group $groups;
    private GroupMember $members;
    private GroupService $groupService;
    private BalanceService $balances;
    private AuditService $audit;

    public function __construct(
        ?Settlement $settlements = null,
        ?Group $groups = null,
        ?GroupMember $members = null,
        ?GroupService $groupService = null,
        ?BalanceService $balances = null,
        ?AuditService $audit = null
    ) {
        $this->settlements = $settlements ?? new Settlement();
        $this->groups = $groups ?? new Group();
        $this->members = $members ?? new GroupMember();
        $this->groupService = $groupService ?? new GroupService($this->groups, $this->members);
        $this->balances = $balances ?? new BalanceService(null, $this->groupService, $this->members);
        $this->audit = $audit ?? new AuditService(null, $this->groupService);
    }

    /**
     * Record a confirmed settlement inside a group (Group Admin ONLY).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function record(int $groupId, int $actorId, array $input, ?string $submissionToken = null): array
    {
        // 1. Only Group Admin can perform financial operations / settlements (§1).
        $context = $this->groupService->requireAdmin($groupId, $actorId);
        if ($this->groupService->isClosed($context['group'])) {
            return self::fail('This group is closed. Reopen it before recording settlements.', [], 409);
        }

        $currency = (string) ($context['group']['currency_code'] ?? 'USD');

        // 2. Reject duplicate submission of the exact same form/payment token.
        if ($submissionToken !== null && !Session::hasSubmissionToken(self::TOKEN_SCOPE, $submissionToken)) {
            return self::fail(
                'This settlement has already been submitted or expired. Refresh the page before trying again.',
                [],
                409
            );
        }

        // 3. Validate settlement fields and paying member.
        $validated = Validator::validateSettlement($input);
        $errors = $validated['errors'];
        $paidTo = $validated['paid_to'] ?? 0;

        $paidByRaw = trim((string) ($input['paid_by'] ?? ''));
        $paidBy = $actorId;
        if ($paidByRaw !== '') {
            if (!ctype_digit($paidByRaw) || (int) $paidByRaw <= 0) {
                $errors['paid_by'] = 'Please select a valid paying member.';
            } else {
                $paidBy = (int) $paidByRaw;
                $senderMembership = $this->members->find($groupId, $paidBy);
                if ($senderMembership === null || $senderMembership['status'] !== 'active') {
                    $errors['paid_by'] = 'The paying user must be an active member of this group.';
                }
            }
        }

        if (!isset($errors['paid_to'])) {
            if ($paidTo === $paidBy) {
                $errors['paid_to'] = 'Payer and recipient must be different members.';
            } else {
                $recipientMembership = $this->members->find($groupId, $paidTo);
                if ($recipientMembership === null || $recipientMembership['status'] !== 'active') {
                    $errors['paid_to'] = 'The recipient must be an active member of this group.';
                }
            }
        }

        if ($errors !== []) {
            return self::fail('Please fix the highlighted errors below.', $errors);
        }

        $amountCents = (int) $validated['amount_cents'];
        $settlementDate = $validated['settlement_date'];

        // 4. Transactional balance recalculation with row locks + atomic insert.
        $txResult = Database::transaction(function () use (
            $groupId,
            $actorId,
            $paidBy,
            $paidTo,
            $amountCents,
            $settlementDate,
            $currency
        ): array {
            $this->groups->lockRow($groupId);

            $outstandingCents = $this->balances->pairwiseOwedCents($groupId, $paidBy, $paidTo, true);

            if ($outstandingCents <= 0) {
                return self::fail(
                    'There is no outstanding debt from this payer to the selected recipient.',
                    ['amount' => 'No outstanding debt exists for this pair.']
                );
            }

            if ($amountCents > $outstandingCents) {
                $formattedMax = Money::format($outstandingCents, $currency);
                return self::fail(
                    "Settlement amount cannot exceed the outstanding balance of {$formattedMax}.",
                    ['amount' => "Maximum payable amount is {$formattedMax}."]
                );
            }

            $amountDecimal = Money::toDecimal($amountCents);
            $settlementId = $this->settlements->create(
                $groupId,
                $paidBy,
                $paidTo,
                $amountDecimal,
                $settlementDate,
                $actorId,
                Settlement::STATUS_CONFIRMED
            );

            $this->audit->recordCreate(
                $groupId,
                $actorId,
                'settlement',
                $settlementId,
                [
                    'paid_by'         => $paidBy,
                    'paid_to'         => $paidTo,
                    'amount'          => $amountDecimal,
                    'settlement_date' => $settlementDate,
                ],
                $paidTo
            );

            return [
                'success'         => true,
                'settlement_id'   => $settlementId,
                'remaining_cents' => $outstandingCents - $amountCents,
            ];
        });

        if (empty($txResult['success'])) {
            return $txResult;
        }

        // Consume single-use token only once the DB transaction has committed.
        if ($submissionToken !== null) {
            Session::consumeSubmissionToken(self::TOKEN_SCOPE, $submissionToken);
        }

        return self::ok(
            'Settlement of ' . Money::format($amountCents, $currency) . ' recorded.',
            [
                'settlement_id'   => $txResult['settlement_id'],
                'remaining_cents' => $txResult['remaining_cents'],
            ]
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function listForGroup(int $groupId, int $actorId): array
    {
        $this->groupService->requireMember($groupId, $actorId);

        return $this->settlements->listForGroup($groupId);
    }

    /** @return array<int, array<string, mixed>> */
    public function listForUser(int $userId, ?int $groupId = null, string $direction = 'all'): array
    {
        if ($groupId !== null && $groupId > 0) {
            $this->groupService->requireMember($groupId, $userId);
        }

        $allowedDirections = ['all', 'paid', 'received'];
        $cleanDirection = in_array($direction, $allowedDirections, true) ? $direction : 'all';

        return $this->settlements->listForUser($userId, $groupId, $cleanDirection);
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
