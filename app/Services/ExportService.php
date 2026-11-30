<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Csv;
use App\Helpers\Money;
use App\Models\Expense;
use App\Models\ExpenseSplit;
use App\Models\Settlement;

/**
 * Generates spreadsheet-safe CSV exports of a group's expense and settlement history.
 */
final class ExportService
{
    private GroupService $groupService;
    private Expense $expenses;
    private ExpenseSplit $splits;
    private Settlement $settlements;

    public function __construct(
        ?GroupService $groupService = null,
        ?Expense $expenses = null,
        ?ExpenseSplit $splits = null,
        ?Settlement $settlements = null
    ) {
        $this->groupService = $groupService ?? new GroupService();
        $this->expenses = $expenses ?? new Expense();
        $this->splits = $splits ?? new ExpenseSplit();
        $this->settlements = $settlements ?? new Settlement();
    }

    /**
     * Export all expenses and settlements in $groupId after verifying active membership.
     *
     * @return array{filename: string, content: string, row_count: int}
     */
    public function buildGroupCsv(int $groupId, int $actorId, ?string $exportDate = null): array
    {
        $context = $this->groupService->requireMember($groupId, $actorId);
        $group = $context['group'];
        $currency = (string) ($group['currency_code'] ?? 'USD');

        $expenseRows = $this->expenses->allForGroup($groupId);
        $expenseIds = array_map(static fn (array $e): int => (int) $e['id'], $expenseRows);
        $splitsByExpense = $this->splits->forExpenses($expenseIds);
        $settlementRows = $this->settlements->allForGroup($groupId);

        $entries = [];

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

            $entries[] = [
                'sort_date' => (string) $expense['expense_date'],
                'sort_type' => 0,
                'row'       => [
                    'Expense',
                    (string) $expense['expense_date'],
                    (string) $expense['description'],
                    $amountFormatted,
                    $currency,
                    (string) $expense['paid_by_name'],
                    $participantNames,
                    $shareBreakdown,
                ],
            ];
        }

        foreach ($settlementRows as $settlement) {
            $statusLabel = $settlement['status'] === Settlement::STATUS_CONFIRMED ? 'Confirmed' : 'Pending';
            $settlementAmount = Money::toDecimal(Money::fromDecimalString((string) $settlement['amount']));
            $entries[] = [
                'sort_date' => (string) $settlement['settlement_date'],
                'sort_type' => 1,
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
