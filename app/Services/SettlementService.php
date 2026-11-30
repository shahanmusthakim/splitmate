<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Session;
use App\Helpers\Money;
use App\Helpers\Validator;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Settlement;

/**
 * Validates and records debt settlements safely inside database transactions.
 *
 * Security & correctness invariants:
 *  - Only the authenticated member can record a payment they sent (paid_by === actorId).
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

    public function __construct(
        ?Settlement $settlements = null,
        ?Group $groups = null,
        ?GroupMember $members = null,
        ?GroupService $groupService = null,
        ?BalanceService $balances = null
    ) {
        $this->settlements = $settlements ?? new Settlement();
        $this->groups = $groups ?? new Group();
        $this->members = $members ?? new GroupMember();
        $this->groupService = $groupService ?? new GroupService($this->groups, $this->members);
        $this->balances = $balances ?? new BalanceService(null, $this->groupService, $this->members);
    }

    /**
     * Record a confirmed settlement from $actorId to another active group member.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function record(int $groupId, int $actorId, array $input, ?string $submissionToken = null): array
    {
        // 1. Actor must belong to this group.
        $context = $this->groupService->requireMember($groupId, $actorId);
        $currency = (string) ($context['group']['currency_code'] ?? 'USD');

        // 2. Reject spoofed sender (paid_by) if supplied in request payload.
        if (isset($input['paid_by']) && (string) $input['paid_by'] !== '' && (int) $input['paid_by'] !== $actorId) {
            throw new HttpException(403, 'You can only record settlements that you paid yourself.');
        }

        // 3. Reject duplicate submission of the exact same form/payment token.
        if ($submissionToken !== null && !Session::hasSubmissionToken(self::TOKEN_SCOPE, $submissionToken)) {
            return self::fail(
                'This settlement has already been submitted or expired. Refresh the page before trying again.',
                [],
                409
            );
        }

        // 4. Validate input fields.
        $validated = Validator::validateSettlement($input);
        $errors = $validated['errors'];
        $paidTo = $validated['paid_to'] ?? 0;

        if (!isset($errors['paid_to'])) {
            if ($paidTo === $actorId) {
                $errors['paid_to'] = 'You cannot record a settlement to yourself.';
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

        // 5. Transactional balance recalculation with row locks + atomic insert.
        $txResult = Database::transaction(function () use (
            $groupId,
            $actorId,
            $paidTo,
            $amountCents,
            $settlementDate,
            $currency
        ): array {
            $this->groups->lockRow($groupId);

            $outstandingCents = $this->balances->pairwiseOwedCents($groupId, $actorId, $paidTo, true);

            if ($outstandingCents <= 0) {
                return self::fail(
                    'You do not owe this member any money in this group.',
                    ['amount' => 'No outstanding debt exists with this member.']
                );
            }

            if ($amountCents > $outstandingCents) {
                $formattedMax = Money::format($outstandingCents, $currency);
                return self::fail(
                    "Settlement amount cannot exceed the outstanding balance of {$formattedMax}.",
                    ['amount' => "Maximum payable amount is {$formattedMax}."]
                );
            }

            $settlementId = $this->settlements->create(
                $groupId,
                $actorId,
                $paidTo,
                Money::toDecimal($amountCents),
                $settlementDate,
                $actorId,
                Settlement::STATUS_CONFIRMED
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
