<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\AdminAction;
use App\Models\User;
use App\Services\Wallet;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\TestCase;

/** Admin → Players → Export All Players: every account for the owner's records (owner, 13 Dec 2026). */
class PlayerExportTest extends TestCase
{
    private function signInAdmin(): User
    {
        $a = $this->admin();
        $a->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
        $a->refresh();
        $this->actingAs($a, 'web');
        Filament::setCurrentPanel('admin');

        return $a;
    }

    private function csv(string $reason = 'Year-end records'): array
    {
        ob_start();
        (new ListUsers)->allCsv($reason)->sendContent();
        $lines = array_map('str_getcsv', array_filter(explode("\n", ltrim((string) ob_get_clean(), "\xEF\xBB\xBF"))));

        return [array_shift($lines), $lines];
    }

    public function test_every_account_is_exported_with_its_details_status_and_balances(): void
    {
        $admin = $this->signInAdmin();
        $alice = $this->player(['first_name' => 'Alice', 'last_name' => 'Smith', 'phone' => '07700 900123', 'postcode' => 'BS1 1AA',
            'marketing_sms' => false, 'marketing_email' => true, 'marketing_email_consent_at' => '2026-11-20 18:30:00']);
        $this->player(['first_name' => 'Excluded', 'self_excluded_until' => now()->addMonths(6), 'marketing_sms' => true]);
        $this->player(['first_name' => 'Closed', 'closed_at' => now()]);
        $this->player(['first_name' => '=cmd', 'phone' => '0117 496 0000']); // a landline is kept as typed, a formula is made text
        app(Wallet::class)->credit($alice, 'winnings', 1234, 'A win', 'test:win');

        [$head, $rows] = $this->csv();
        $this->assertSame(\App\Support\PlayerExport::HEADER, $head);
        $byName = collect($rows)->keyBy(1);
        $this->assertCount(User::query()->count(), $rows); // everyone, not only those who opted in
        $a = array_combine($head, $byName['Alice']);
        $this->assertSame('+447700900123', $a['Mobile']);
        $this->assertSame('BS1 1AA', $a['Postcode']);
        $this->assertSame('Active', $a['Status']);
        $this->assertSame('Yes', $a['Email Marketing']);
        $this->assertSame('2026-11-20 18:30', $a['Email Agreed On']);
        $this->assertSame('No', $a['SMS Marketing']);
        $this->assertSame('12.34', $a['Winnings Balance']);
        $this->assertStringStartsWith('Self-Excluded Until ', array_combine($head, $byName['Excluded'])['Status']);
        $this->assertSame('Closed', array_combine($head, $byName['Closed'])['Status']);
        $this->assertSame('Admin', array_combine($head, collect($rows)->firstWhere(0, (string) $admin->id))['Role']);
        $this->assertTrue($byName->has("'=cmd"));
        $this->assertSame('0117 496 0000', array_combine($head, $byName["'=cmd"])['Mobile']);
        $this->assertNotContains('password', array_map('strtolower', $head));
    }

    public function test_the_admin_must_give_a_reason_and_only_counts_are_logged(): void
    {
        $this->player(['first_name' => 'Alice', 'phone' => '07700 900123']);
        $admin = $this->signInAdmin();
        $n = User::query()->count();

        Livewire::test(ListUsers::class)->mountAction('allExport')->assertMountedActionModalSee("Every account ({$n})")
            ->callMountedAction()->assertHasActionErrors(['reason' => 'required']);
        Livewire::test(ListUsers::class)->mountAction('allExport')->setActionData(['reason' => 'Year-end records'])
            ->callMountedAction()->assertHasNoActionErrors()->assertFileDownloaded('all-players-'.now('Europe/London')->format('Y-m-d').'.csv');

        $log = AdminAction::query()->where('action', 'players.all_exported')->sole();
        $this->assertSame($admin->id, $log->admin_id);
        $this->assertSame('Year-end records', $log->reason);
        $this->assertSame(['players' => $n], $log->detail);
        $this->assertStringNotContainsString('7700', json_encode($log->toArray()));
        $this->assertStringNotContainsString('Alice', json_encode($log->toArray()));
    }

    public function test_players_cannot_reach_it(): void
    {
        $this->actingAs($this->player(), 'web');
        $this->get('/admin/users')->assertForbidden();
    }
}
