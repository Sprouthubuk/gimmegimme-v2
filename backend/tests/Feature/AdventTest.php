<?php

namespace Tests\Feature;

use App\Filament\Resources\AdventDoors\Pages\ListAdventDoors;
use App\Models\AdventDoor;
use App\Models\LedgerEntry;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** The Advent Calendar (docs/advent-calendar.md). */
class AdventTest extends TestCase
{
    private function on(string $ukTime): void
    {
        Setting::put('feature_advent', '1');
        $this->travelTo(Carbon::parse($ukTime, 'Europe/London'));
    }

    public function test_it_is_off_until_switched_on_and_only_shows_in_december(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 09:00', 'Europe/London'));
        $u = $this->player();
        $this->assertNull($this->getJson('/api/site')->json('advent'));
        $this->actingAs($u)->getJson('/api/me/advent')->assertNotFound();
        $this->actingAs($u)->postJson('/api/me/advent/1/open')->assertNotFound()->assertJsonPath('code', 'advent_off');

        $this->on('2026-11-30 23:59');
        $this->assertNull($this->getJson('/api/site')->json('advent'), 'nothing shows before 1 December');
        $this->travelTo(Carbon::parse('2026-12-01 00:00', 'Europe/London'));
        $this->assertSame(['today' => 1], $this->getJson('/api/site')->json('advent'), 'door 1 at midnight UK time');
        $this->travelTo(Carbon::parse('2026-12-27 10:00', 'Europe/London'));
        $this->assertSame(['today' => null], $this->getJson('/api/site')->json('advent'), 'shown after the 24th, nothing to open');
    }

    public function test_a_player_opens_todays_door_once_and_gets_the_credit_with_an_expiry(): void
    {
        $this->on('2026-12-01 08:30');
        $u = $this->player();
        $cal = $this->actingAs($u)->getJson('/api/me/advent')->assertOk();
        $cal->assertJsonPath('today', 1)->assertJsonPath('canOpen', true)->assertJsonCount(24, 'doors')
            ->assertJsonPath('doors.0.state', 'today')->assertJsonPath('doors.1.state', 'locked')
            ->assertJsonPath('doors.0.rewardPence', null)->assertJsonPath('doors.0.title', null);

        $r = $this->actingAs($u)->postJson('/api/me/advent/1/open')->assertOk()
            ->assertJsonPath('rewardPence', 25)->assertJsonPath('title', 'Ho Ho Ho!');
        $this->assertSame(25, $this->wallet()->balances($u->refresh())['bonus']);
        $e = LedgerEntry::query()->where('reference', 'advent:2026:1:'.$u->id)->sole();
        $this->assertTrue($e->expires_at->equalTo(now()->addDays(7)), 'expires after the setting (7 days)');
        $this->assertNotNull($r->json('creditExpiresAt'));

        $this->actingAs($u)->postJson('/api/me/advent/1/open')->assertOk()->assertJsonPath('rewardPence', 25);
        $this->assertSame(25, $this->wallet()->balances($u->refresh())['bonus'], 'opening again pays nothing more');
        $this->actingAs($u)->getJson('/api/me/advent')->assertJsonPath('doors.0.state', 'opened')->assertJsonPath('doors.0.rewardPence', 25);

        $this->actingAs($u)->postJson('/api/me/advent/2/open')->assertStatus(422)->assertJsonPath('code', 'not_today');
        $this->assertSame(25, $this->wallet()->balances($u->refresh())['bonus']);
    }

    public function test_only_todays_door_opens_and_a_missed_day_stays_missed(): void
    {
        $this->on('2026-12-01 20:00');
        $u = $this->player();
        $this->actingAs($u)->postJson('/api/me/advent/1/open')->assertOk();

        $this->travelTo(Carbon::parse('2026-12-03 07:00', 'Europe/London'));
        $cal = $this->actingAs($u)->getJson('/api/me/advent')->assertOk();
        $this->assertSame(['opened', 'missed', 'today', 'locked'], array_slice(array_column($cal->json('doors'), 'state'), 0, 4));
        $this->actingAs($u)->postJson('/api/me/advent/2/open')->assertStatus(422)->assertJsonPath('code', 'not_today');
        $this->actingAs($u)->postJson('/api/me/advent/3/open')->assertOk()->assertJsonPath('rewardPence', 10);

        $this->travelTo(Carbon::parse('2026-12-24 23:59', 'Europe/London'));
        $this->actingAs($u)->postJson('/api/me/advent/24/open')->assertOk()->assertJsonPath('rewardPence', 100);
        $this->travelTo(Carbon::parse('2026-12-25 00:01', 'Europe/London'));
        $this->actingAs($u)->postJson('/api/me/advent/25/open')->assertStatus(422);
        $this->assertSame(135, $this->wallet()->balances($u->refresh())['bonus']);
    }

    public function test_the_same_checks_as_playing_apply(): void
    {
        $this->on('2026-12-05 12:00');
        foreach ([
            'staff' => ['is_staff' => true],
            'self_excluded' => ['self_excluded_until' => now()->addMonths(6)],
            'cool_off' => ['cool_off_until' => now()->addDay()],
            'under_18' => ['date_of_birth' => now()->subYears(17)],
            'email_unverified' => ['email_verified_at' => null],
        ] as $reason => $attrs) {
            $u = $this->player($attrs);
            $this->actingAs($u)->getJson('/api/me/advent')->assertOk()->assertJsonPath('canOpen', false);
            $this->actingAs($u)->postJson('/api/me/advent/5/open')->assertForbidden()->assertJsonPath('code', $reason);
            $this->assertSame(0, LedgerEntry::query()->where('user_id', $u->id)->count(), $reason);
        }
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/me/advent/5/open')->assertUnauthorized();
    }

    public function test_a_doors_reward_is_locked_once_opened_and_the_admin_sees_the_totals(): void
    {
        $this->on('2026-12-12 10:00');
        $a = $this->player();
        $b = $this->player();
        $door = AdventDoor::query()->where('year', 2026)->where('day', 12)->sole();
        $door->update(['reward_pence' => 150, 'message' => 'Live draws tonight!']);
        $this->actingAs($a)->postJson('/api/me/advent/12/open')->assertOk()->assertJsonPath('rewardPence', 150)->assertJsonPath('message', 'Live draws tonight!');
        $this->actingAs($b)->postJson('/api/me/advent/12/open')->assertOk();

        $door->refresh()->update(['title' => 'Twelve Days Of Gimme!']);
        $this->expectExceptionMessage('its reward can’t change');
        try {
            $door->refresh()->update(['reward_pence' => 500]);
        } finally {
            $this->assertSame(150, $door->fresh()->reward_pence);
            $this->actingAs($this->admin());
            Livewire::test(ListAdventDoors::class)->assertCanSeeTableRecords([$door])->assertSee('£3.00');
        }
    }

    public function test_the_2026_doors_total_six_pounds_ten_at_most(): void
    {
        $doors = AdventDoor::query()->where('year', 2026)->orderBy('day')->get();
        $this->assertSame(range(1, 24), $doors->pluck('day')->all());
        $this->assertSame(610, (int) $doors->sum('reward_pence'));
        $this->assertSame(24, $doors->pluck('title')->unique()->count());
    }
}
