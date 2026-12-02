<?php

namespace App\Tracking;

use App\Models\Order;
use App\Support\EmailAudience;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Klaviyo email marketing (owner, 2 Dec 2026; docs/klaviyo.md), run every minute by `gimme:klaviyo-sync`.
 *
 * - Who Klaviyo may email comes only from App\Support\EmailAudience. A player who joins it is subscribed to the
 *   list (with the date they agreed); one who leaves it (unticked, self-excluded, on a break, on hold, closed,
 *   became staff) is unsubscribed within a minute. Only changes are sent, so someone who unsubscribes from a
 *   Klaviyo email is never subscribed again unless they tick the box on the site again.
 * - Paid ticket orders of subscribed players go as "Placed Order" events, once each (unique id = order number).
 *   Value is real money only: never bonus credit.
 * - Only email, first name and order details leave the site. The key lives in KLAVIYO_PRIVATE_KEY only; nothing
 *   runs without it and the list id. Klaviyo's replies are never logged, only the HTTP status.
 */
final class Klaviyo
{
    private const BATCH = 100;

    private const MAX_ATTEMPTS = 5;

    public static function configured(): bool
    {
        return (string) config('services.klaviyo.private_key') !== '' && (string) config('services.klaviyo.list_id') !== '';
    }

    /** @return array{subscribed: int, unsubscribed: int, orders: int} */
    public function sync(): array
    {
        $done = ['subscribed' => 0, 'unsubscribed' => 0, 'orders' => 0];
        if (! self::configured()) {
            return $done;
        }
        $done['unsubscribed'] = $this->unsubscribeLeavers();
        $done['subscribed'] = $this->subscribeJoiners();
        $done['orders'] = $this->sendOrders();

        return $done;
    }

    private function api(): PendingRequest
    {
        return Http::timeout(20)->baseUrl('https://a.klaviyo.com/api')->acceptJson()->asJson()->withHeaders([
            'Authorization' => 'Klaviyo-API-Key '.config('services.klaviyo.private_key'),
            'revision' => (string) config('services.klaviyo.revision'),
        ]);
    }

    /** POST, true when Klaviyo took it. Logs the status only. */
    private function post(string $path, array $body, string $what): bool
    {
        try {
            $res = $this->api()->post($path, $body);
            if ($res->successful()) {
                return true;
            }
            Log::warning('Klaviyo refused '.$what, ['status' => $res->status()]);
        } catch (\Throwable $e) {
            Log::warning('Klaviyo not reached for '.$what);
        }

        return false;
    }

    private function unsubscribeLeavers(): int
    {
        $inside = EmailAudience::query()->select('id');
        $rows = DB::table('klaviyo_profiles')->where('subscribed', true)
            ->where(fn ($q) => $q->whereNotIn('user_id', $inside)
                // Same player, new address: the old address leaves too.
                ->orWhereExists(fn ($e) => $e->from('users')->whereColumn('users.id', 'klaviyo_profiles.user_id')->whereColumn('users.email', '!=', 'klaviyo_profiles.email')))
            ->orderBy('user_id')->get(['user_id', 'email']);
        $n = 0;
        foreach ($rows->chunk(self::BATCH) as $chunk) {
            $ok = $this->post('/profile-subscription-bulk-delete-jobs', ['data' => [
                'type' => 'profile-subscription-bulk-delete-job',
                'attributes' => ['profiles' => ['data' => $chunk->map(fn ($r) => ['type' => 'profile', 'attributes' => [
                    'email' => $r->email,
                    'subscriptions' => ['email' => ['marketing' => ['consent' => 'UNSUBSCRIBED']]],
                ]])->values()->all()]],
                'relationships' => ['list' => ['data' => ['type' => 'list', 'id' => (string) config('services.klaviyo.list_id')]]],
            ]], 'unsubscribe');
            if ($ok) {
                DB::table('klaviyo_profiles')->whereIn('user_id', $chunk->pluck('user_id'))->update(['subscribed' => false, 'synced_at' => now(), 'updated_at' => now()]);
                $n += $chunk->count();
            }
        }

        return $n;
    }

    private function subscribeJoiners(): int
    {
        $users = EmailAudience::query()
            ->whereNotExists(fn ($e) => $e->from('klaviyo_profiles')->whereColumn('klaviyo_profiles.user_id', 'users.id')
                ->where('klaviyo_profiles.subscribed', true)->whereColumn('klaviyo_profiles.email', 'users.email'))
            ->orderBy('id')->limit(300)->get(['id', 'first_name', 'email', 'marketing_email_consent_at']);
        $n = 0;
        foreach ($users->chunk(self::BATCH) as $chunk) {
            // First name on the profile, so emails can say "Hi Sam".
            foreach ($chunk as $u) {
                $this->post('/profile-import', ['data' => ['type' => 'profile', 'attributes' => array_filter([
                    'email' => strtolower(trim((string) $u->email)),
                    'first_name' => $u->first_name ?: null,
                    'properties' => ['Source' => 'Gimme Gimme website'],
                ])]], 'profile');
            }
            $ok = $this->post('/profile-subscription-bulk-create-jobs', ['data' => [
                'type' => 'profile-subscription-bulk-create-job',
                'attributes' => [
                    'profiles' => ['data' => $chunk->map(fn ($u) => ['type' => 'profile', 'attributes' => [
                        'email' => strtolower(trim((string) $u->email)),
                        'subscriptions' => ['email' => ['marketing' => array_filter([
                            'consent' => 'SUBSCRIBED',
                            'consented_at' => ($u->marketing_email_consent_at ?? now())->toIso8601String(),
                        ])]],
                    ]])->values()->all()],
                    // They agreed on the site, with a date: Klaviyo mustn't send its own confirmation email.
                    'historical_import' => true,
                ],
                'relationships' => ['list' => ['data' => ['type' => 'list', 'id' => (string) config('services.klaviyo.list_id')]]],
            ]], 'subscribe');
            if (! $ok) {
                continue;
            }
            foreach ($chunk as $u) {
                DB::table('klaviyo_profiles')->updateOrInsert(['user_id' => $u->id],
                    ['email' => strtolower(trim((string) $u->email)), 'subscribed' => true, 'synced_at' => now(), 'updated_at' => now(), 'created_at' => now()]);
            }
            $n += $chunk->count();
        }

        return $n;
    }

    private function sendOrders(): int
    {
        $subscribed = DB::table('klaviyo_profiles')->where('subscribed', true)->select('user_id');
        Order::query()->where('order_type', 'tickets')->where('status', 'paid')->whereIn('user_id', $subscribed)
            ->whereNotExists(fn ($e) => $e->from('klaviyo_orders')->whereColumn('klaviyo_orders.order_id', 'orders.id'))
            ->orderBy('id')->pluck('id')
            ->each(fn ($id) => DB::table('klaviyo_orders')->insertOrIgnore(['order_id' => $id, 'status' => 'ready', 'created_at' => now(), 'updated_at' => now()]));

        $n = 0;
        // Every minute for the first few tries, then hourly, so fixing the key in Forge lets every order through.
        $due = DB::table('klaviyo_orders')->whereIn('status', ['ready', 'failed'])
            ->where(fn ($q) => $q->where('attempts', '<', self::MAX_ATTEMPTS)->orWhere('updated_at', '<=', now()->subHour()))
            ->orderBy('order_id')->limit(200)->pluck('order_id');
        foreach (Order::query()->whereIn('id', $due)->with(['user:id,email,first_name', 'lines.competition:id,title,slug'])->get() as $o) {
            // Real money only: what was paid minus any bonus credit used.
            $real = max(0, (int) $o->total_pence - (int) $o->paid_bonus_pence);
            $items = $o->lines->map(fn ($l) => ['Competition' => $l->competition?->title, 'Tickets' => (int) $l->quantity,
                'URL' => $l->competition ? rtrim((string) config('app.frontend_url'), '/').'/competitions/'.$l->competition->slug : null])->values()->all();
            $ok = $o->user && $this->post('/events', ['data' => ['type' => 'event', 'attributes' => [
                'properties' => ['OrderNumber' => $o->number, 'Items' => $items, 'Competitions' => array_values(array_filter(array_column($items, 'Competition'))),
                    'TicketCount' => array_sum(array_column($items, 'Tickets'))],
                'metric' => ['data' => ['type' => 'metric', 'attributes' => ['name' => 'Placed Order']]],
                'profile' => ['data' => ['type' => 'profile', 'attributes' => ['email' => strtolower(trim((string) $o->user->email))]]],
                'value' => round($real / 100, 2),
                'value_currency' => 'GBP',
                'unique_id' => $o->number,
                'time' => ($o->paid_at ?? $o->updated_at)->toIso8601String(),
            ]]], 'order');
            $row = DB::table('klaviyo_orders')->where('order_id', $o->id);
            $row->update($ok
                ? ['status' => 'sent', 'sent_at' => now(), 'last_error' => null, 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]
                : ['status' => 'failed', 'last_error' => 'Not accepted', 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);
            $n += $ok ? 1 : 0;
        }

        return $n;
    }
}
