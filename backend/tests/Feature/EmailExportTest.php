<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\AdminAction;
use App\Models\User;
use App\Support\EmailAudience;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\TestCase;

/** Admin → Players → Export Email List: only players who agreed to marketing emails and may be sent them. */
class EmailExportTest extends TestCase
{
    private function emailable(string $name, array $attrs = []): User
    {
        return $this->player(['first_name' => $name, 'email' => strtolower($name).'@example.com',
            'marketing_email' => true, 'marketing_email_consent_at' => '2026-11-20 18:30:00', ...$attrs]);
    }

    public function test_only_players_who_may_be_emailed_are_exported(): void
    {
        $this->emailable('Alice');
        $this->emailable('Bea', ['self_excluded_until' => now()->subDay(), 'cool_off_until' => now()->subHour()]); // both over
        foreach ([
            $this->emailable('NoTick', ['marketing_email' => false, 'marketing_email_consent_at' => null]),
            $this->emailable('Unconfirmed', ['email_verified_at' => null]),
            $this->emailable('Excluded', ['self_excluded_until' => now()->addMonths(6)]),
            $this->emailable('OnBreak', ['cool_off_until' => now()->addDays(7)]),
            $this->emailable('OnHold', ['on_hold_at' => now()]),
            $this->emailable('Closed', ['closed_at' => now()]),
            $this->emailable('Young', ['date_of_birth' => now()->subYears(17)->toDateString()]),
            $this->emailable('Staff', ['is_staff' => true]),
        ] as $notEmailed) {
            $this->assertNotNull($notEmailed->id);
        }
        $this->admin()->forceFill(['marketing_email' => true])->save();

        $rows = EmailAudience::rows();
        $this->assertSame(['Alice', 'Bea'], array_column($rows, 0));
        $this->assertSame(['alice@example.com', 'bea@example.com'], array_column($rows, 1));
        $this->assertSame('2026-11-20 18:30', $rows[0][2]); // UK time
    }

    public function test_the_admin_downloads_it_and_only_counts_are_logged(): void
    {
        $this->emailable('Alice');
        $this->emailable('=cmd', ['email' => 'cmd@example.com']); // a name a spreadsheet would run as a formula

        $admin = $this->admin();
        $admin->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
        $this->actingAs($admin->refresh(), 'web');
        Filament::setCurrentPanel('admin');
        Livewire::test(ListUsers::class)->assertOk()
            ->mountAction('emailExport')->assertMountedActionModalSee('confirmed their email: 2')
            ->callMountedAction()->assertFileDownloaded('email-list-'.now('Europe/London')->format('Y-m-d').'.csv');

        $log = AdminAction::query()->where('action', 'players.email_exported')->sole();
        $this->assertSame(['players' => 2], $log->detail);
        $this->assertStringNotContainsString('example.com', json_encode($log->toArray())); // never an address in the log

        ob_start();
        (new ListUsers)->emailCsv()->sendContent();
        $file = (string) ob_get_clean();
        $this->assertStringContainsString("\"First Name\",Email,\"Agreed On (UK time)\"\n", $file);
        $this->assertStringContainsString("Alice,alice@example.com,\"2026-11-20 18:30\"\n", $file);
        $this->assertStringContainsString("'=cmd,cmd@example.com", $file);
    }
}
