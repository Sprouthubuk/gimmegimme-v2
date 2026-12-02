<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may be sent email marketing: the only list an email export is built from. A player is in it only if they ticked
 * email marketing, have confirmed their email address, are 18 or over, and are not closed, on hold, self-excluded,
 * on a break, an admin or staff. Never pick players for marketing any other way.
 */
final class EmailAudience
{
    /** @return Builder<User> */
    public static function query(): Builder
    {
        $now = now();

        return User::query()
            ->where('marketing_email', true)
            ->whereNotNull('email_verified_at')->whereNotNull('email')->where('email', '!=', '')
            ->whereNull('closed_at')->whereNull('on_hold_at')
            ->where(fn ($q) => $q->whereNull('self_excluded_until')->orWhere('self_excluded_until', '<=', $now))
            ->where(fn ($q) => $q->whereNull('cool_off_until')->orWhere('cool_off_until', '<=', $now))
            ->whereNotNull('date_of_birth')->where('date_of_birth', '<=', $now->copy()->subYears(18)->toDateString())
            ->where('is_admin', false)->where('is_staff', false);
    }

    /**
     * The export: first name, email and when they agreed (UK time).
     *
     * @return list<list<string>>
     */
    public static function rows(): array
    {
        $rows = [];
        foreach (self::query()->select(['id', 'first_name', 'email', 'marketing_email_consent_at'])->lazyById(500) as $u) {
            $rows[] = [(string) $u->first_name, strtolower(trim((string) $u->email)), $u->marketing_email_consent_at?->setTimezone('Europe/London')->format('Y-m-d H:i') ?? ''];
        }

        return $rows;
    }
}
