<?php

namespace App\Services;

use App\Exceptions\RefusedException;
use App\Models\AdventDoor;
use App\Models\AdventOpen;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The Advent Calendar (docs/advent-calendar.md). From 1 to 24 Dec (UK days) one door a day opens for every signed-in
 * player who may play (PlayCheck::block: not staff, 18+, email confirmed, not self-excluded, on a break, on hold or closed).
 * Every player gets the same set reward behind the same door: no chance, no purchase. It goes to the bonus balance with
 * an expiry, paid once (reference advent:{year}:{day}:{user}). Only today's door opens; a missed day stays missed.
 * The calendar shows from 1 to 31 Dec while the feature is on.
 */
final class Advent
{
    public const DOORS = 24;

    public function __construct(private Wallet $wallet, private PlayCheck $check) {}

    public static function on(): bool
    {
        return Setting::bool('feature_advent');
    }

    /** Today in the UK. */
    public static function today(): Carbon
    {
        return now('Europe/London')->startOfDay();
    }

    /** True from 1 to 31 Dec while the feature is on. */
    public static function showing(): bool
    {
        return self::on() && self::today()->month === 12;
    }

    /** Which door opens today, or null outside 1–24 Dec. */
    public static function todaysDay(): ?int
    {
        $t = self::today();

        return $t->month === 12 && $t->day <= self::DOORS ? $t->day : null;
    }

    public static function creditDays(): int
    {
        return Settings::bounded('advent_credit_days', 1, 60);
    }

    /** What the player's calendar shows: every door, with today's, the opened ones and the missed ones. */
    public function calendar(User $user): array
    {
        $year = self::today()->year;
        $today = self::todaysDay();
        $doors = AdventDoor::query()->where('year', $year)->orderBy('day')->get();
        $opened = AdventOpen::query()->where('user_id', $user->id)->whereIn('advent_door_id', $doors->pluck('id'))->get()->keyBy('advent_door_id');
        $past = self::today()->month === 12 ? self::today()->day : 0;

        return [
            'year' => $year,
            'today' => $today,
            'canOpen' => $this->check->block($user) === null,
            'blockedReason' => ($r = $this->check->block($user)) ? (PlayCheck::MESSAGES[$r] ?? null) : null,
            'creditDays' => self::creditDays(),
            'doors' => $doors->map(function (AdventDoor $d) use ($opened, $today, $past) {
                $o = $opened->get($d->id);
                $state = match (true) {
                    $o !== null => 'opened',
                    $d->day === $today => 'today',
                    $d->day < $past => 'missed',
                    default => 'locked',
                };

                return [
                    'day' => $d->day,
                    'state' => $state,
                    // What's behind a door is shown only once this player has opened it.
                    'title' => $o ? $d->title : null,
                    'rewardPence' => $o ? $o->reward_pence : null,
                    'message' => $o ? $d->message : null,
                ];
            })->values()->all(),
        ];
    }

    /** Open today's door for this player: once, paid at once. */
    public function open(User $user, int $day): array
    {
        if (! self::on()) {
            throw new RefusedException('The Advent Calendar isn’t open.', 'advent_off', 404);
        }
        if ($day !== self::todaysDay()) {
            throw new RefusedException($day > (self::todaysDay() ?? 0) ? 'No peeking! That door opens on '.$day.' December.' : 'That door has gone. Today’s door is the one to open.', 'not_today');
        }
        if ($reason = $this->check->block($user)) {
            throw new RefusedException(PlayCheck::MESSAGES[$reason], $reason, 403);
        }
        $year = self::today()->year;

        return DB::transaction(function () use ($user, $day, $year) {
            $this->wallet->lock($user->id);
            $door = AdventDoor::query()->where('year', $year)->where('day', $day)->first();
            if (! $door) {
                throw new RefusedException('There’s nothing behind this door yet.', 'no_door');
            }
            $open = AdventOpen::query()->where('advent_door_id', $door->id)->where('user_id', $user->id)->first();
            if (! $open) {
                $open = AdventOpen::query()->create(['advent_door_id' => $door->id, 'user_id' => $user->id, 'reward_pence' => $door->reward_pence, 'opened_at' => now()]);
                if ($door->reward_pence > 0) {
                    $this->wallet->credit($user, 'bonus', $door->reward_pence, 'Advent Calendar: door '.$day,
                        "advent:{$year}:{$day}:{$user->id}", null, now()->addDays(self::creditDays()));
                }
            }

            return ['day' => $day, 'title' => $door->title, 'rewardPence' => $open->reward_pence, 'message' => $door->message,
                'creditExpiresAt' => $open->reward_pence > 0 ? $open->opened_at->copy()->addDays(self::creditDays())->toIso8601String() : null];
        });
    }
}
