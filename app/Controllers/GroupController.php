<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Helpers\Validator;
use App\Services\BalanceService;
use App\Services\DepositService;
use App\Services\ExpenseService;
use App\Services\FinancialPeriodService;
use App\Services\GroupService;
use App\Services\SettlementService;

/**
 * Group pages and membership actions.
 *
 * All routes are behind AuthMiddleware. Permission checks (member/admin)
 * happen inside GroupService, so a hand-crafted request cannot skip them.
 */
final class GroupController extends BaseController
{
    private const SCRIPTS = ['js/groups.js', 'js/expenses.js', 'js/settlements.js'];

    private GroupService $groups;
    private ExpenseService $expenses;
    private BalanceService $balances;
    private SettlementService $settlements;
    private DepositService $deposits;
    private FinancialPeriodService $periods;

    public function __construct(
        ?GroupService $groups = null,
        ?ExpenseService $expenses = null,
        ?BalanceService $balances = null,
        ?SettlementService $settlements = null,
        ?DepositService $deposits = null,
        ?FinancialPeriodService $periods = null
    ) {
        $this->groups = $groups ?? new GroupService();
        $this->expenses = $expenses ?? new ExpenseService(null, null, null, $this->groups);
        $this->balances = $balances ?? new BalanceService(null, $this->groups);
        $this->settlements = $settlements ?? new SettlementService(null, null, null, $this->groups, $this->balances);
        $this->deposits = $deposits ?? new DepositService(null, null, null, $this->groups);
        $this->periods = $periods ?? new FinancialPeriodService(null, null, $this->groups);
    }

    public function index(Request $request): void
    {
        View::render('groups/index', [
            'title'   => 'Groups',
            'groups'  => $this->groups->listForUser($this->userId()),
        ]);
    }

    public function create(Request $request): void
    {
        View::render('groups/create', [
            'title'      => 'Create group',
            'errors'     => Session::pullErrors(),
            'old'        => Session::pullOldInput(),
            'currencies' => GroupService::CURRENCIES,
            'scripts'    => self::SCRIPTS,
        ]);
    }

    public function store(Request $request): void
    {
        $input = $request->all();
        $result = $this->groups->create($this->userId(), $input);
        $groupId = $result['group_id'] ?? 0;

        $this->respond($request, $result, '/groups/' . $groupId, '/groups/create', ['group_id' => $groupId], $input);
    }

    public function show(Request $request, string $id): void
    {
        $groupId = $this->parseId($id);
        $details = $this->groups->details($groupId, $this->userId());

        $paidByQuery = (string) $request->query('paid_by', '');
        $paidByFilter = $paidByQuery === 'group'
            ? 'group'
            : (ctype_digit($paidByQuery) && (int) $paidByQuery > 0 ? (int) $paidByQuery : null);

        $filters = [
            'q'         => trim((string) $request->query('q', '')),
            'paid_by'   => $paidByFilter,
            'date_from' => Validator::sanitizeDateFilter((string) $request->query('date_from', '')),
            'date_to'   => Validator::sanitizeDateFilter((string) $request->query('date_to', '')),
        ];
        $page = ctype_digit((string) $request->query('page', '1')) ? (int) $request->query('page', '1') : 1;
        $expensesPage = $this->expenses->listForGroup($groupId, $this->userId(), $filters, $page, 8);
        $balancesSummary = $this->balances->groupSummary($groupId, $this->userId());
        $groupSettlements = $this->settlements->listForGroup($groupId, $this->userId());
        $depositsData = $this->deposits->forGroup($groupId, $this->userId());
        $periodSummaries = $this->periods->listSummariesForGroup($groupId, $this->userId());
        $settlementToken = Session::issueSubmissionToken(SettlementService::TOKEN_SCOPE);

        View::render('groups/show', [
            'title'             => $details['group']['name'],
            'group'             => $details['group'],
            'members'           => $details['members'],
            'membershipHistory' => $details['membershipHistory'] ?? [],
            'isAdmin'           => $details['membership']['role'] === 'admin',
            'currentUserId'     => $this->userId(),
            'expensesData'      => $expensesPage,
            'filters'           => $filters,
            'balancesSummary'   => $balancesSummary,
            'groupSettlements'  => $groupSettlements,
            'depositsData'      => $depositsData,
            'periodSummaries'   => $periodSummaries,
            'settlementToken'   => $settlementToken,
            'errors'            => Session::pullErrors(),
            'old'               => Session::pullOldInput(),
            'scripts'           => self::SCRIPTS,
        ]);
    }

    public function edit(Request $request, string $id): void
    {
        $groupId = $this->parseId($id);
        $context = $this->groups->requireAdmin($groupId, $this->userId());

        View::render('groups/edit', [
            'title'   => 'Edit ' . $context['group']['name'],
            'group'   => $context['group'],
            'errors'  => Session::pullErrors(),
            'old'     => Session::pullOldInput(),
            'scripts' => self::SCRIPTS,
        ]);
    }

    public function update(Request $request, string $id): void
    {
        $groupId = $this->parseId($id);
        $input = $request->all();
        $result = $this->groups->update($groupId, $this->userId(), $input);

        $this->respond($request, $result, "/groups/{$groupId}", "/groups/{$groupId}/edit", [], $input);
    }

    public function destroy(Request $request, string $id): void
    {
        $groupId = $this->parseId($id);
        $result = $this->groups->delete($groupId, $this->userId(), (string) $request->input('confirm_name', ''));

        $this->respond($request, $result, '/groups', "/groups/{$groupId}/edit");
    }

    public function close(Request $request, string $id): void
    {
        $groupId = $this->parseId($id);
        $reason = (string) $request->input('reason', '');
        $result = $this->groups->closeGroup($groupId, $this->userId(), $reason);

        $this->respond($request, $result, "/groups/{$groupId}", "/groups/{$groupId}/edit");
    }

    public function reopen(Request $request, string $id): void
    {
        $groupId = $this->parseId($id);
        $reason = (string) $request->input('reason', '');
        $result = $this->groups->reopenGroup($groupId, $this->userId(), $reason);

        $this->respond($request, $result, "/groups/{$groupId}", "/groups/{$groupId}/edit");
    }

    public function addMember(Request $request, string $id): void
    {
        $groupId = $this->parseId($id);
        $email = (string) $request->input('email', '');
        $effectiveFromRaw = trim((string) $request->input('effective_from', ''));
        $effectiveFrom = $effectiveFromRaw !== '' ? $effectiveFromRaw : null;
        $result = $this->groups->addMember($groupId, $this->userId(), $email, $effectiveFrom);

        $this->respond(
            $request,
            $result,
            "/groups/{$groupId}",
            "/groups/{$groupId}",
            ['member' => $result['member'] ?? null],
            ['email' => $email, 'effective_from' => $effectiveFromRaw]
        );
    }

    public function removeMember(Request $request, string $id, string $userId): void
    {
        $groupId = $this->parseId($id);
        $result = $this->groups->removeMember($groupId, $this->userId(), $this->parseId($userId));

        $this->respond($request, $result, "/groups/{$groupId}", "/groups/{$groupId}");
    }

    public function changeRole(Request $request, string $id, string $userId): void
    {
        $groupId = $this->parseId($id);
        $role = (string) $request->input('role', '');
        $result = $this->groups->changeRole($groupId, $this->userId(), $this->parseId($userId), $role);

        $this->respond($request, $result, "/groups/{$groupId}", "/groups/{$groupId}");
    }

    public function leave(Request $request, string $id): void
    {
        $groupId = $this->parseId($id);
        $result = $this->groups->leave($groupId, $this->userId());

        $this->respond($request, $result, '/groups', "/groups/{$groupId}");
    }

    private function userId(): int
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw new HttpException(401);
        }

        return $userId;
    }

    /** Route IDs must be positive integers; anything else is a 404. */
    private function parseId(string $value): int
    {
        if (!ctype_digit($value) || (int) $value < 1) {
            throw new HttpException(404, 'This group could not be found.');
        }

        return (int) $value;
    }
}
