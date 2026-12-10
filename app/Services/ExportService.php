<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Csv;
use App\Helpers\Money;
use App\Models\Expense;
use App\Models\ExpenseSplit;
use App\Models\GroupDeposit;
use App\Models\GroupMember;
use App\Models\IndividualExpense;
use App\Models\Settlement;

/**
 * Generates spreadsheet-safe CSV exports of a group's active deposit,
 * expense, individual charge, and settlement history respecting role privacy.
 */
final class ExportService
{
    private GroupService $groupService;
    private Expense $expenses;
    private ExpenseSplit $splits;
    private Settlement $settlements;
    private GroupDeposit $deposits;
    private IndividualExpense $individualExpenses;

    public function __construct(
        ?GroupService $groupService = null,
        ?Expense $expenses = null,
        ?ExpenseSplit $splits = null,
        ?Settlement $settlements = null,
        ?GroupDeposit $deposits = null,
        ?IndividualExpense $individualExpenses = null
    ) {
        $this->groupService = $groupService ?? new GroupService();
        $this->expenses = $expenses ?? new Expense();
        $this->splits = $splits ?? new ExpenseSplit();
        $this->settlements = $settlements ?? new Settlement();
        $this->deposits = $deposits ?? new GroupDeposit();
        $this->individualExpenses = $individualExpenses ?? new IndividualExpense();
    }

    /**
     * Export active deposits, expenses, settlements, and visible individual charges in $groupId.
     *
     * @return array{filename: string, content: string, row_count: int}
     */
    public function buildGroupCsv(int $groupId, int $actorId, ?string $exportDate = null): array
    {
        $context = $this->groupService->requireMember($groupId, $actorId);
        $group = $context['group'];
        $currency = (string) ($group['currency_code'] ?? 'USD');
        $isAdmin = $context['membership']['role'] === GroupMember::ROLE_ADMIN;

        $expenseRows = $this->expenses->allForGroup($groupId);
        $expenseIds = array_map(static fn (array $e): int => (int) $e['id'], $expenseRows);
        $splitsByExpense = $this->splits->forExpenses($expenseIds);
        $settlementRows = $this->settlements->allForGroup($groupId);
        $depositRows = $this->deposits->allForGroup($groupId);
        $individualRows = $this->individualExpenses->listForGroup(
            $groupId,
            $isAdmin ? null : $actorId,
            null,
            false,
            200
        );

        $entries = [];

        foreach ($depositRows as $deposit) {
            $depositAmount = Money::toDecimal(Money::fromDecimalString((string) $deposit['amount']));
            $notePart = (string) (($deposit['note'] ?? '') !== '' ? $deposit['note'] : 'Group pool deposit');
            $methodPart = !empty($deposit['payment_method']) ? ' [' . $deposit['payment_method'] . ']' : '';
            $entries[] = [
                'sort_date' => (string) $deposit['deposit_date'],
                'sort_type' => 0,
                'row'       => [
                    'Deposit',
                    (string) $deposit['deposit_date'],
                    $notePart . $methodPart,
                    $depositAmount,
                    $currency,
                    (string) $deposit['member_name'],
                    'Group Balance',
                    !empty($deposit['period_key']) ? 'Deposited (' . $deposit['period_key'] . ')' : 'Deposited',
                ],
            ];
        }

        foreach ($expenseRows as $expense) {
            $expId = (int) $expense['id'];
            $itemSplits = $splitsByExpense[$expId] ?? [];

            $participantNames = implode(', ', array_map(
                static fn (array $s): string => (string) $s['full_name'],
                $itemSplits
            ));
            $shareBreakdown = implode('; ', array_map(
                static fn (array $s): string => $s['full_name'] . ': ' . Money::toDecimal(Money::fromDecimalString((string) $s['amount'])),
                $itemSplits
            ));
            $amountFormatted = Money::toDecimal(Money::fromDecimalString((string) $expense['amount']));
            $paidByLabel = $expense['paid_by'] === null ? 'Group Balance' : (string) $expense['paid_by_name'];

            $entries[] = [
                'sort_date' => (string) $expense['expense_date'],
                'sort_type' => 1,
                'row'       => [
                    'Expense',
                    (string) $expense['expense_date'],
                    (string) $expense['description'],
                    $amountFormatted,
                    $currency,
                    $paidByLabel,
                    $participantNames,
                    $shareBreakdown,
                ],
            ];
        }

        foreach ($individualRows as $ind) {
            $indAmount = Money::toDecimal(Money::fromDecimalString((string) $ind['amount']));
            $typeLabel = ucfirst(str_replace('_', ' ', (string) ($ind['expense_type'] ?? 'extra_bill')));
            $entries[] = [
                'sort_date' => (string) $ind['expense_date'],
                'sort_type' => 2,
                'row'       => [
                    'Individual Charge',
                    (string) $ind['expense_date'],
                    "[{$typeLabel}] " . (string) $ind['description'],
                    $indAmount,
                    $currency,
                    (string) $ind['member_name'],
                    'Individual Member',
                    !empty($ind['period_key']) ? (string) $ind['period_key'] : 'Recorded',
                ],
            ];
        }

        foreach ($settlementRows as $settlement) {
            $statusLabel = $settlement['status'] === Settlement::STATUS_CONFIRMED ? 'Confirmed' : 'Pending';
            $settlementAmount = Money::toDecimal(Money::fromDecimalString((string) $settlement['amount']));
            $entries[] = [
                'sort_date' => (string) $settlement['settlement_date'],
                'sort_type' => 3,
                'row'       => [
                    'Settlement',
                    (string) $settlement['settlement_date'],
                    'Settlement payment',
                    $settlementAmount,
                    $currency,
                    (string) $settlement['paid_by_name'],
                    (string) $settlement['paid_to_name'],
                    $statusLabel,
                ],
            ];
        }

        // Chronological order, newest first.
        usort($entries, static function (array $a, array $b): int {
            $dateCmp = strcmp($b['sort_date'], $a['sort_date']);
            return $dateCmp !== 0 ? $dateCmp : ($a['sort_type'] <=> $b['sort_type']);
        });

        $headers = [
            'Type',
            'Date',
            'Description',
            'Amount',
            'Currency',
            'Paid By',
            'Participants / Paid To',
            'Per-Person Share / Status',
        ];

        $rows = array_map(static fn (array $e): array => $e['row'], $entries);

        return [
            'filename'  => Csv::safeFilename((string) $group['name'], $exportDate),
            // Column 3 ("Amount") holds validated positive DECIMAL(10,2) strings.
            'content'   => Csv::encode($headers, $rows, [3]),
            'row_count' => count($rows),
        ];
    }
}
