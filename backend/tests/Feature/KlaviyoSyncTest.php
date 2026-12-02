<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** Klaviyo (docs/klaviyo.md): only EmailAudience is subscribed, leavers are unsubscribed, orders go once with real money only. */
class KlaviyoSyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.klaviyo.private_key' => 'pk_test_secret', 'services.klaviyo.list_id' => 'LIST1']);
        Http::preventStrayRequests();
        Http::fake(fn (Request $r) => $this->refuse
            ? Http::response(['errors' => [['detail' => 'Bad alice@example.com']]], 400)
            : Http::response(null, 202));
    }

    private bool $refuse = false;

    private function emailable(string $name, array $attrs = []): User
    {
        return $this->player(['first_name' => $name, 'email' => strtolower($name).'@example.com',
            'marketing_email' => true, 'marketing_email_consent_at' => '2026-11-20 18:30:00', ...$attrs]);
    }

    /** @return list<array{0: string, 1: array}> path and body of every call */
    private function calls(): array
    {
        return Http::recorded()->map(fn ($p) => [parse_url($p[0]->url(), PHP_URL_PATH), $p[0]->data()])->values()->all();
    }

    private function emailsIn(string $path): array
    {
        return collect($this->calls())->filter(fn ($c) => $c[0] === $path)
            ->flatMap(fn ($c) => collect($c[1]['data']['attributes']['profiles']['data'] ?? [])->pluck('attributes.email'))->values()->all();
    }

    private function paidOrder(User $u, string $number, int $total, int $bonus = 0): Order
    {
        $o = Order::query()->create(['number' => $number, 'user_id' => $u->id, 'order_type' => 'tickets', 'status' => 'paid',
            'total_pence' => $total, 'card_pence' => $total - $bonus, 'wallet_pence' => $bonus, 'paid_bonus_pence' => $bonus, 'paid_at' => now()]);
        $c = $this->competition('draw', ['title' => 'Win £500 Tax-Free Cash']);
        $o->lines()->create(['competition_id' => $c->id, 'quantity' => 5, 'unit_pence' => intdiv($total, 5), 'line_pence' => $total]);

        return $o;
    }

    public function test_without_the_key_or_list_nothing_is_sent(): void
    {
        config(['services.klaviyo.private_key' => null]);
        $this->emailable('Alice');
        $this->artisan('gimme:klaviyo-sync')->assertOk();
        Http::assertNothingSent();
    }

    public function test_only_players_who_may_be_emailed_are_subscribed_once_with_their_consent_date(): void
    {
        $this->emailable('Alice');
        $this->emailable('NoTick', ['marketing_email' => false, 'marketing_email_consent_at' => null]);
        $this->emailable('Excluded', ['self_excluded_until' => now()->addMonths(6)]);
        $this->emailable('Staff', ['is_staff' => true]);

        $this->artisan('gimme:klaviyo-sync')->assertOk();
        $this->assertSame(['alice@example.com'], $this->emailsIn('/api/profile-subscription-bulk-create-jobs'));
        $job = collect($this->calls())->firstWhere(0, '/api/profile-subscription-bulk-create-jobs')[1]['data'];
        $this->assertTrue($job['attributes']['historical_import']);
        $this->assertSame('LIST1', $job['relationships']['list']['data']['id']);
        $this->assertStringStartsWith('2026-11-20T18:30:00', $job['attributes']['profiles']['data'][0]['attributes']['subscriptions']['email']['marketing']['consented_at']);
        $profile = collect($this->calls())->firstWhere(0, '/api/profile-import')[1]['data']['attributes'];
        $this->assertSame(['email' => 'alice@example.com', 'first_name' => 'Alice', 'properties' => ['Source' => 'Gimme Gimme website']], $profile);

        // Nothing new the second time.
        $before = count($this->calls());
        $this->artisan('gimme:klaviyo-sync')->assertOk();
        $this->assertCount($before, $this->calls());
    }

    public function test_a_player_who_self_excludes_or_unticks_is_unsubscribed_at_once(): void
    {
        $alice = $this->emailable('Alice');
        $bea = $this->emailable('Bea');
        $this->artisan('gimme:klaviyo-sync');
        $alice->forceFill(['self_excluded_until' => now()->addMonths(6)])->save();
        $bea->forceFill(['marketing_email' => false])->save();
        $this->artisan('gimme:klaviyo-sync');

        $this->assertEqualsCanonicalizing(['alice@example.com', 'bea@example.com'], $this->emailsIn('/api/profile-subscription-bulk-delete-jobs'));
        $this->assertSame(0, DB::table('klaviyo_profiles')->where('subscribed', true)->count());
    }

    public function test_a_changed_email_unsubscribes_the_old_address_and_subscribes_the_new(): void
    {
        $alice = $this->emailable('Alice');
        $this->artisan('gimme:klaviyo-sync');
        $alice->forceFill(['email' => 'alice.new@example.com'])->save();
        $this->artisan('gimme:klaviyo-sync');

        $this->assertSame(['alice@example.com'], $this->emailsIn('/api/profile-subscription-bulk-delete-jobs'));
        $this->assertSame(['alice@example.com', 'alice.new@example.com'], $this->emailsIn('/api/profile-subscription-bulk-create-jobs'));
        $this->assertSame('alice.new@example.com', DB::table('klaviyo_profiles')->where('user_id', $alice->id)->value('email'));
    }

    public function test_paid_orders_go_once_as_placed_order_with_real_money_only(): void
    {
        $alice = $this->emailable('Alice');
        $nobody = $this->player(['email' => 'nobody@example.com']); // never agreed: their orders never go
        $this->paidOrder($alice, 'GG-K1', 500, 200);
        $this->paidOrder($nobody, 'GG-K2', 500);

        $this->artisan('gimme:klaviyo-sync');
        $this->artisan('gimme:klaviyo-sync');

        $events = collect($this->calls())->where(0, '/api/events')->values();
        $this->assertCount(1, $events);
        $e = $events[0][1]['data']['attributes'];
        $this->assertSame('Placed Order', $e['metric']['data']['attributes']['name']);
        $this->assertSame('GG-K1', $e['unique_id']);
        $this->assertSame(3.0, (float) $e['value']); // £5 less £2 bonus credit
        $this->assertSame('GBP', $e['value_currency']);
        $this->assertSame('alice@example.com', $e['profile']['data']['attributes']['email']);
        $this->assertSame([['Competition' => 'Win £500 Tax-Free Cash', 'Tickets' => 5]], collect($e['properties']['Items'])->map(fn ($i) => array_diff_key($i, ['URL' => 1]))->all());
        $this->assertSame('sent', DB::table('klaviyo_orders')->value('status'));
    }

    public function test_a_refusal_is_retried_and_neither_the_key_nor_klaviyos_reply_is_logged(): void
    {
        $this->refuse = true;
        Log::spy();
        $this->emailable('Alice');
        $this->artisan('gimme:klaviyo-sync')->assertOk();
        $this->assertSame(0, DB::table('klaviyo_profiles')->count()); // not marked: tried again next minute
        Log::shouldHaveReceived('warning')->withArgs(function ($msg, $ctx = []) {
            $all = $msg.json_encode($ctx);

            return ! str_contains($all, 'pk_test_secret') && ! str_contains($all, 'alice@') && ($ctx['status'] ?? null) === 400;
        });
        Log::shouldNotHaveReceived('warning', [\Mockery::on(fn ($m) => str_contains((string) $m, 'alice@'))]);

        $this->refuse = false;
        $this->artisan('gimme:klaviyo-sync');
        $this->assertSame(1, DB::table('klaviyo_profiles')->where('subscribed', true)->count());
    }

    public function test_a_refused_order_keeps_trying_hourly_after_five_minutes(): void
    {
        $this->refuse = true;
        $alice = $this->emailable('Alice');
        DB::table('klaviyo_profiles')->insert(['user_id' => $alice->id, 'email' => 'alice@example.com', 'subscribed' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->paidOrder($alice, 'GG-K9', 500);
        foreach (range(1, 6) as $i) {
            $this->artisan('gimme:klaviyo-sync');
        }
        $this->assertSame(5, (int) DB::table('klaviyo_orders')->value('attempts')); // stops every minute after five

        $this->refuse = false; // the key is fixed
        $this->travel(61)->minutes();
        $this->artisan('gimme:klaviyo-sync');
        $this->assertSame('sent', DB::table('klaviyo_orders')->value('status'));
    }

    public function test_it_runs_every_minute(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('gimme:klaviyo-sync');
    }
}
