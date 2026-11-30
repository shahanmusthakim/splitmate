<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use LogicException;

/**
 * Deterministic equal expense splitting in integer cents.
 *
 * Avoids floating-point rounding drift and distributes indivisible
 * remainder cents (+1 cent each) to the first participants in order.
 */
final class SplitService
{
    /**
     * Split $totalCents equally across $participantIds.
     *
     * @param array<int, int|string> $participantIds Ordered participant user IDs
     * @return array<int, int> Map of [user_id => share_in_cents]
     */
    public function splitEqually(int $totalCents, array $participantIds): array
    {
        if ($totalCents < 1) {
            throw new InvalidArgumentException('Total amount must be at least 1 cent.');
        }

        $uniqueIds = [];
        foreach ($participantIds as $id) {
            $intId = (int) $id;
            if ($intId > 0 && !in_array($intId, $uniqueIds, true)) {
                $uniqueIds[] = $intId;
            }
        }

        $count = count($uniqueIds);
        if ($count === 0) {
            throw new InvalidArgumentException('At least one participant is required.');
        }

        if ($totalCents < $count) {
            throw new InvalidArgumentException('Total amount is too small to assign at least 1 cent per participant.');
        }

        $baseShare = intdiv($totalCents, $count);
        $remainder = $totalCents % $count;

        $shares = [];
        foreach ($uniqueIds as $index => $userId) {
            $shares[$userId] = $baseShare + ($index < $remainder ? 1 : 0);
        }

        if (array_sum($shares) !== $totalCents) {
            throw new LogicException('Calculated shares do not sum to total expense amount.');
        }

        return $shares;
    }
}
