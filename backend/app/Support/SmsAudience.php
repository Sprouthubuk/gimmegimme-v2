<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may be sent SMS marketing: the only list an SMS export is built from. A player is in it only if they ticked
 * SMS marketing and have a UK mobile, are 18 or over, and are not closed, on hold, self-excluded, on a break, an
 * admin or staff. Never pick players for marketing any other way.
 */
final class SmsAudience
{
    /** @return Builder<User> */
    public static function query(): Builder
    {
        $now = now();

        return User::query()
            ->where('marketing_sms', true)
            ->whereNotNull('phone')->where('phone', '!=', '')
            ->whereNull('closed_at')->whereNull('on_hold_at')
            ->where(fn ($q) => $q->whereNull('self_excluded_until')->orWhere('self_excluded_until', '<=', $now))
            ->where(fn ($q) => $q->whereNull('cool_off_until')->orWhere('cool_off_until', '<=', $now))
            ->whereNotNull('date_of_birth')->where('date_of_birth', '<=', $now->copy()->subYears(18)->toDateString())
            ->where('is_admin', false)->where('is_staff', false);
    }

    /**
     * The export: first name, mobile (+44…) and when they agreed (UK time). A number that isn't a valid UK mobile
     * is left out and counted, so the list never carries a number an SMS tool would refuse.
     *
     * @return array{rows: list<list<string>>, skipped: int}
     */
    public static function rows(): array
    {
        $rows = [];
        $skipped = 0;
        foreach (self::query()->select(['id', 'first_name', 'phone', 'marketing_sms_consent_at'])->lazyById(500) as $u) {
            $mobile = UkMobile::normalise($u->phone);
            if ($mobile === null) {
                $skipped++;

                continue;
            }
            $rows[] = [(string) $u->first_name, $mobile, $u->marketing_sms_consent_at?->setTimezone('Europe/London')->format('Y-m-d H:i') ?? ''];
        }

        return ['rows' => $rows, 'skipped' => $skipped];
    }
}
