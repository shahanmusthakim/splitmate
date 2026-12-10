<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Services\DepositService;

/**
 * Handles admin-only group pool deposits and deposit deletions.
 */
final class DepositController extends BaseController
{
    private DepositService $deposits;

    public function __construct(?DepositService $deposits = null)
    {
        $this->deposits = $deposits ?? new DepositService();
    }

    public function store(Request $request, string $id): void
    {
        $groupId = $this->parseId($id, 'This group could not be found.');
        $input = $request->all();
        $result = $this->deposits->create($groupId, $this->userId(), $input);

        $this->respond(
            $request,
            $result,
            "/groups/{$groupId}",
            "/groups/{$groupId}",
            [
                'deposit_id'         => $result['deposit_id'] ?? null,
                'pool_balance_cents' => $result['pool_balance_cents'] ?? null,
            ],
            $input
        );
    }

    public function update(Request $request, string $id, string $depositId): void
    {
        $groupId = $this->parseId($id, 'This group could not be found.');
        $depId = $this->parseId($depositId, 'This deposit record could not be found.');
        $input = $request->all();
        $result = $this->deposits->update($groupId, $depId, $this->userId(), $input);

        $this->respond(
            $request,
            $result,
            "/groups/{$groupId}",
            "/groups/{$groupId}",
            [
                'deposit_id'         => $depId,
                'pool_balance_cents' => $result['pool_balance_cents'] ?? null,
            ],
            $input
        );
    }

    public function reverse(Request $request, string $id, string $depositId): void
    {
        $groupId = $this->parseId($id, 'This group could not be found.');
        $depId = $this->parseId($depositId, 'This deposit record could not be found.');
        $reason = (string) $request->input('reason', '');
        $result = $this->deposits->reverse($groupId, $depId, $this->userId(), $reason);

        $this->respond($request, $result, "/groups/{$groupId}", "/groups/{$groupId}");
    }

    public function destroy(Request $request, string $id, string $depositId): void
    {
        $this->reverse($request, $id, $depositId);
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
}
