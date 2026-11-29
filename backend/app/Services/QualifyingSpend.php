<?php

namespace App\Services;

use App\Models\Competition;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Spend to unlock (owner, 29 Nov 2026; docs/free-entry.md). What a player has spent on tickets in real money (card,
 * deposit and winnings: never bonus credit) on orders paid since a competition opened. Refunded, unpaid and £0 orders
 * don't count, and nor do wallet top-ups until the money is spent on tickets.
 */
final class QualifyingSpend
{
    /** When counting starts for a competition: when it opened (its opening time, else when it was published). */
    public static function from(Competition $c): ?CarbonInterface
    {
        return $c->opens_at ?? $c->published_at;
    }

    public function since(User $user, CarbonInterface $from): int
    {
        // Bonus is part of an order's total, never more than it, so total less bonus is the real money on each order.
        $row = Order::query()
            ->where('user_id', $user->id)->where('order_type', 'tickets')->where('status', 'paid')
            ->where('paid_at', '>=', $from)
            ->selectRaw('COALESCE(SUM(total_pence), 0) AS total, COALESCE(SUM(paid_bonus_pence), 0) AS bonus')
            ->first();

        return max(0, (int) $row->total - (int) $row->bonus);
    }

    /** The player's spend towards this competition's minimum, or null if it has none. */
    public function forCompetition(User $user, Competition $c): ?int
    {
        $from = self::from($c);
        if (! $c->needsSpend() || ! $from) {
            return null;
        }

        return $this->since($user, $from);
    }
}
