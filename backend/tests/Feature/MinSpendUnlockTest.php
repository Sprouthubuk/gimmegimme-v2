<?php

namespace Tests\Feature;

use App\Models\Competition;
use App\Models\Order;
use App\Models\User;
use App\Services\Postal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Spend to unlock (owner, 29 Nov 2026; docs/free-entry.md): a free competition that needs a minimum spend since it opened. */
class MinSpendUnlockTest extends TestCase
{
    private function unlockable(int $minSpend = 500): Competition
    {
        return $this->competition('draw', ['is_free' => true, 'price_pence' => 0, 'max_per_person' => 1, 'max_tickets' => 50,
            'gimme_box_enabled' => false, 'min_spend_pence' => $minSpend]);
    }

    /** Buy tickets in a paid competition, paying from the wallet bucket given. */
    private function spend(User $u, int $pence, string $bucket = 'deposit'): string
    {
        $paid = $this->competition('draw', ['price_pence' => 100, 'max_tickets' => 1000, 'gimme_box_enabled' => false]);
        $this->topUp($u, $pence, $bucket);

        return $this->actingAs($u)->postJson('/api/checkout', ['lines' => [['competitionId' => $paid->id, 'quantity' => intdiv($pence, 100)]],
            'payWith' => 'wallet', 'requestId' => (string) Str::uuid()])->assertCreated()->json('order.number');
    }

    private function claim(User $u, Competition $c)
    {
        return $this->actingAs($u)->postJson("/api/competitions/{$c->slug}/free-entry");
    }

    public function test_it_unlocks_only_after_the_minimum_spend_since_it_opened(): void
    {
        $u = $this->player();
        $this->spend($u, 500); // before the competition opened: doesn't count

        $this->travel(1)->minutes();
        $c = $this->unlockable(500);
        $this->actingAs($u)->getJson("/api/competitions/{$c->slug}")->assertJsonPath('mySpendPence', 0);
        $this->claim($u, $c)->assertStatus(422)->assertJsonPath('code', 'min_spend');

        $this->travel(1)->minutes();
        $this->spend($u, 400);
        $this->claim($u, $c)->assertStatus(422)->assertJsonPath('code', 'min_spend')
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'Spend £5.00 on tickets since') && str_contains($m, 'spent £4.00 so far'));

        $this->spend($u, 100); // £5.00 in total since it opened
        $this->actingAs($u)->getJson("/api/competitions/{$c->slug}")->assertJsonPath('mySpendPence', 500);
        $this->claim($u, $c)->assertCreated();
        $this->claim($u, $c)->assertStatus(422)->assertJsonPath('code', 'already_entered');
    }

    public function test_bonus_credit_and_refunded_orders_dont_count(): void
    {
        $c = $this->unlockable(500);
        $this->travel(1)->minutes();

        $bonus = $this->player();
        $this->spend($bonus, 500, 'bonus');
        $this->claim($bonus, $c)->assertStatus(422)->assertJsonPath('code', 'min_spend');

        $refunded = $this->player();
        $number = $this->spend($refunded, 500);
        DB::table('orders')->where('number', $number)->update(['status' => 'refunded']);
        $this->claim($refunded, $c)->assertStatus(422)->assertJsonPath('code', 'min_spend');

        $winnings = $this->player();
        $this->spend($winnings, 500, 'winnings'); // winnings are real money
        $this->claim($winnings, $c)->assertCreated();
    }

    public function test_a_top_up_alone_doesnt_unlock_it_and_the_usual_checks_still_apply(): void
    {
        $c = $this->unlockable(500);
        $this->travel(1)->minutes();
        $u = $this->player();
        $this->topUp($u, 2000);
        $this->claim($u, $c)->assertStatus(422)->assertJsonPath('code', 'min_spend');

        $excluded = $this->player();
        $this->spend($excluded, 500);
        $excluded->forceFill(['self_excluded_until' => now()->addMonth()])->save();
        $this->claim($excluded, $c)->assertForbidden();
    }

    public function test_a_signed_out_visitor_sees_the_minimum_but_no_spend(): void
    {
        $c = $this->unlockable(500);
        $this->getJson("/api/competitions/{$c->slug}")->assertOk()->assertJsonPath('minSpendPence', 500)
            ->assertJsonPath('mySpendPence', null)->assertJsonPath('spendFrom', fn ($v) => is_string($v) && $v !== '');
        $this->getJson('/api/competitions')->assertOk()->assertJsonPath('data.0.minSpendPence', 500);
    }

    public function test_without_a_minimum_it_works_as_before(): void
    {
        $c = $this->unlockable(0);
        $this->getJson("/api/competitions/{$c->slug}")->assertJsonPath('minSpendPence', null);
        $this->claim($this->player(), $c)->assertCreated();
    }

    public function test_postal_entry_never_needs_the_spend(): void
    {
        $c = $this->unlockable(500);
        $u = $this->player();
        $this->assertSame(0, Order::query()->where('user_id', $u->id)->count(), 'never spent a penny');
        $entry = app(Postal::class)->log($c, $u->email, now(), $this->admin());
        $this->assertSame('entered', $entry->status, 'postal entry needs no spend');
    }

    public function test_the_minimum_is_fixed_once_published(): void
    {
        $this->assertContains('min_spend_pence', Competition::LOCKED_WHEN_PUBLISHED);
    }
}
