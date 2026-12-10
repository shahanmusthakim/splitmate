<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Helpers\JsonResponse;
use App\Helpers\Money;
use App\Helpers\Validator;
use App\Models\Expense;
use App\Services\DepositService;
use App\Services\ExpenseService;
use App\Services\GroupService;

/**
 * Handles creating, viewing, editing, deleting, and filtering group expenses.
 */
final class ExpenseController extends BaseController
{
    private const SCRIPTS = ['js/expenses.js'];

    private ExpenseService $expenses;
    private GroupService $groups;
    private DepositService $deposits;

    public function __construct(
        ?ExpenseService $expenses = null,
        ?GroupService $groups = null,
        ?DepositService $deposits = null
    ) {
        $this->expenses = $expenses ?? new ExpenseService();
        $this->groups = $groups ?? new GroupService();
        $this->deposits = $deposits ?? new DepositService(null, null, null, $this->groups);
    }

    public function create(Request $request, string $id): void
    {
        $groupId = $this->parseId($id, 'This group could not be found.');
        $this->groups->requireAdmin($groupId, $this->userId());
        $details = $this->groups->details($groupId, $this->userId());
        if ($this->groups->isClosed($details['group'])) {
            throw new HttpException(409, 'This group is closed. Reopen it before adding expenses.');
        }

        $depositsData = $this->deposits->forGroup($groupId, $this->userId());

        $old = Session::pullOldInput();
        $members = $details['members'];
        $expenseDate = (string) ($old['expense_date'] ?? date('Y-m-d'));
        $eligible = $this->expenses->eligibleMembersForDate($groupId, $this->userId(), $expenseDate);
        $defaultParticipants = $eligible !== []
            ? array_map(static fn (array $m): int => (int) $m['user_id'], $eligible)
            : array_map(static fn (array $m): int => (int) $m['user_id'], $members);

        View::render('expenses/create', [
            'title'           => 'Add expense — ' . $details['group']['name'],
            'group'           => $details['group'],
            'members'         => $members,
            'categories'      => Expense::CATEGORIES,
            'currentUserId'   => $this->userId(),
            'poolLimitCents'  => $depositsData['summary']['available_cents'],
            'errors'          => Session::pullErrors(),
            'old'             => $old,
            'participantIds'  => $this->resolveSelectedParticipants($old, $defaultParticipants),
            'scripts'         => self::SCRIPTS,
        ]);
    }

    public function store(Request $request, string $id): void
    {
        $groupId = $this->parseId($id, 'This group could not be found.');
        $input = $request->all();
        $result = $this->expenses->create($groupId, $this->userId(), $input);

        if ($request->wantsJson() && $result['success']) {
            Session::flash('success', $result['message']);
        }

        $this->respond(
            $request,
            $result,
            "/groups/{$groupId}",
            "/groups/{$groupId}/expenses/create",
            [
                'expense_id' => $result['expense_id'] ?? null,
                'redirect'   => Url::to("/groups/{$groupId}"),
            ],
            $input
        );
    }

    public function edit(Request $request, string $id, string $expenseId): void
    {
        $groupId = $this->parseId($id, 'This group could not be found.');
        $expId = $this->parseId($expenseId, 'This expense could not be found.');

        $data = $this->expenses->getForEdit($groupId, $expId, $this->userId());
        $depositsData = $this->deposits->forGroup($groupId, $this->userId());
        $poolLimitCents = $depositsData['summary']['available_cents'];
        if ($data['expense']['paid_by'] === null) {
            $poolLimitCents += Money::fromDecimalString((string) $data['expense']['amount']);
        }
        $old = Session::pullOldInput();

        View::render('expenses/edit', [
            'title'          => 'Edit expense — ' . $data['group']['name'],
            'group'          => $data['group'],
            'expense'        => $data['expense'],
            'members'        => $data['members'],
            'categories'     => Expense::CATEGORIES,
            'currentUserId'  => $this->userId(),
            'poolLimitCents' => $poolLimitCents,
            'errors'         => Session::pullErrors(),
            'old'            => $old,
            'participantIds' => $this->resolveSelectedParticipants($old, $data['participant_ids']),
            'scripts'        => self::SCRIPTS,
        ]);
    }

    public function update(Request $request, string $id, string $expenseId): void
    {
        $groupId = $this->parseId($id, 'This group could not be found.');
        $expId = $this->parseId($expenseId, 'This expense could not be found.');
        $input = $request->all();
        $result = $this->expenses->update($groupId, $expId, $this->userId(), $input);

        if ($request->wantsJson() && $result['success']) {
            Session::flash('success', $result['message']);
        }

        $this->respond(
            $request,
            $result,
            "/groups/{$groupId}",
            "/groups/{$groupId}/expenses/{$expId}/edit",
            [
                'expense_id' => $expId,
                'redirect'   => Url::to("/groups/{$groupId}"),
            ],
            $input
        );
    }

    public function reverse(Request $request, string $id, string $expenseId): void
    {
        $groupId = $this->parseId($id, 'This group could not be found.');
        $expId = $this->parseId($expenseId, 'This expense could not be found.');
        $reason = (string) $request->input('reason', '');
        $result = $this->expenses->reverse($groupId, $expId, $this->userId(), $reason);

        $this->respond(
            $request,
            $result,
            "/groups/{$groupId}",
            "/groups/{$groupId}",
            ['expense_id' => $expId]
        );
    }

    public function destroy(Request $request, string $id, string $expenseId): void
    {
        $this->reverse($request, $id, $expenseId);
    }

    /**
     * JSON API endpoint for listing/filtering/paginating expenses via Fetch.
     */
    public function apiList(Request $request, string $id): void
    {
        $groupId = $this->parseId($id, 'This group could not be found.');
        $paidByQuery = (string) $request->query('paid_by', '');
        $paidByFilter = $paidByQuery === 'group'
            ? 'group'
            : (ctype_digit($paidByQuery) && (int) $paidByQuery > 0 ? (int) $paidByQuery : null);

        $filters = [
            'q'         => (string) $request->query('q', ''),
            'paid_by'   => $paidByFilter,
            'category'  => trim((string) $request->query('category', '')),
            'period_id' => trim((string) $request->query('period_id', '')),
            'date_from' => Validator::sanitizeDateFilter((string) $request->query('date_from', '')),
            'date_to'   => Validator::sanitizeDateFilter((string) $request->query('date_to', '')),
        ];
        $page = ctype_digit((string) $request->query('page', '1')) ? (int) $request->query('page', '1') : 1;

        $paginated = $this->expenses->listForGroup($groupId, $this->userId(), $filters, $page);
        $paginated['total_formatted'] = Money::format($paginated['total_cents']);

        JsonResponse::success($paginated);
    }

    /**
     * JSON API returning eligible members on a calendar date (late-joiner enforcement helper).
     */
    public function apiEligibleMembers(Request $request, string $id): void
    {
        $groupId = $this->parseId($id, 'This group could not be found.');
        $date = Validator::sanitizeDateFilter((string) $request->query('date', date('Y-m-d')));
        if ($date === '') {
            JsonResponse::error('Please provide a valid date (YYYY-MM-DD).', 422, ['date' => 'Invalid date.']);
            return;
        }

        $members = $this->expenses->eligibleMembersForDate($groupId, $this->userId(), $date);
        JsonResponse::success(['date' => $date, 'members' => $members]);
    }

    private function userId(): int
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw new HttpException(401);
        }

        return $userId;
    }

    private function parseId(string $value, string $notFoundMessage): int
    {
        if (!ctype_digit($value) || (int) $value < 1) {
            throw new HttpException(404, $notFoundMessage);
        }

        return (int) $value;
    }

    /**
     * @param array<string, mixed> $old
     * @param array<int, int> $fallback
     * @return array<int, int>
     */
    private function resolveSelectedParticipants(array $old, array $fallback): array
    {
        if (isset($old['participants']) && is_array($old['participants'])) {
            return array_values(array_map('intval', $old['participants']));
        }

        return $fallback;
    }
}
