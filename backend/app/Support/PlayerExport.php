<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Admin → Players → Export All Players: every account with its details, for the owner's own records (owner, 13 Dec 2026).
 * Not a marketing list: who may be emailed or texted comes only from EmailAudience / SmsAudience. Never a password,
 * card, bank or ID-document detail; the log holds counts only.
 */
final class PlayerExport
{
    public const HEADER = [
        'ID', 'First Name', 'Last Name', 'Email', 'Email Confirmed', 'Mobile', 'Date Of Birth',
        'Address Line 1', 'Address Line 2', 'City', 'Postcode', 'Joined (UK time)', 'Role', 'Status', 'ID Verified',
        'Email Marketing', 'Email Agreed On', 'SMS Marketing', 'SMS Agreed On',
        'Deposit Balance', 'Bonus Balance', 'Winnings Balance', 'Topped Up', 'Card Spent On Tickets', 'Ticket Orders', 'Last Order (UK time)',
    ];

    /** The column holding the mobile, kept as +44… for the CSV. */
    public const MOBILE_COLUMN = 5;

    /** @return list<list<string|int>> */
    public static function rows(): array
    {
        $money = Reports::allPlayersMoney();
        $uk = fn ($t) => $t ? Carbon::parse($t)->timezone('Europe/London')->format('Y-m-d H:i') : '';
        $pounds = fn (int $p) => number_format($p / 100, 2, '.', '');
        $rows = [];
        User::query()->orderBy('id')->chunk(500, function ($users) use (&$rows, $money, $uk, $pounds) {
            foreach ($users as $u) {
                $m = $money[$u->id] ?? ['deposit' => 0, 'bonus' => 0, 'winnings' => 0, 'toppedUp' => 0, 'cardOnTickets' => 0, 'ticketOrders' => 0, 'lastOrderAt' => null];
                $rows[] = [
                    $u->id, (string) $u->first_name, (string) $u->last_name, (string) $u->email, $u->email_verified_at ? 'Yes' : 'No',
                    UkMobile::normalise($u->phone) ?? (string) $u->phone, $u->date_of_birth?->format('Y-m-d') ?? '',
                    (string) $u->address_line1, (string) $u->address_line2, (string) $u->city, (string) $u->postcode,
                    $uk($u->created_at), $u->is_admin ? 'Admin' : ($u->is_staff ? 'Staff' : 'Player'), self::status($u),
                    $u->id_verified_at ? 'Yes' : 'No',
                    $u->marketing_email ? 'Yes' : 'No', $uk($u->marketing_email_consent_at),
                    $u->marketing_sms ? 'Yes' : 'No', $uk($u->marketing_sms_consent_at),
                    $pounds($m['deposit']), $pounds($m['bonus']), $pounds($m['winnings']), $pounds($m['toppedUp']), $pounds($m['cardOnTickets']),
                    $m['ticketOrders'], $uk($m['lastOrderAt']),
                ];
            }
        });

        return $rows;
    }

    private static function status(User $u): string
    {
        $date = fn ($t) => $t->timezone('Europe/London')->format('Y-m-d');

        return match (true) {
            $u->closed_at !== null => 'Closed',
            $u->self_excluded_until?->isFuture() => 'Self-Excluded Until '.$date($u->self_excluded_until),
            $u->cool_off_until?->isFuture() => 'On A Break Until '.$date($u->cool_off_until),
            $u->on_hold_at !== null => 'On Hold',
            default => 'Active',
        };
    }
}
