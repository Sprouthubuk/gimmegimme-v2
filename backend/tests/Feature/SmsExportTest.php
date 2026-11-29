<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\AdminAction;
use App\Models\User;
use App\Support\SmsAudience;
use App\Support\UkMobile;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\TestCase;

/** Admin → Players → Export SMS List: only players who may be texted, numbers ready for an SMS tool. */
class SmsExportTest extends TestCase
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

    private function texter(string $name, array $attrs = []): User
    {
        return $this->player(['first_name' => $name, 'phone' => '07700 900'.str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT),
            'marketing_sms' => true, 'marketing_sms_consent_at' => '2026-11-20 18:30:00', ...$attrs]);
    }

    public function test_uk_mobiles_are_read_however_they_are_typed(): void
    {
        foreach (['07700 900123', '07700900123', '+44 7700 900123', '+44 (0)7700 900123', '0044 7700-900123', '447700900123', '(07700) 900.123'] as $typed) {
            $this->assertSame('+447700900123', UkMobile::normalise($typed), $typed);
        }
        foreach ([null, '', '0117 496 0000', '020 7946 0000', '12345', '07700 90012', '07700 9001234', '+1 202 555 0100', '<script>'] as $bad) {
            $this->assertNull(UkMobile::normalise($bad), (string) $bad);
        }
    }

    public function test_only_players_who_may_be_texted_are_exported(): void
    {
        $in = $this->texter('Alice');
        $old = $this->texter('Bea', ['self_excluded_until' => now()->subDay(), 'cool_off_until' => now()->subHour()]); // both over
        foreach ([
            $this->texter('NoTick', ['marketing_sms' => false, 'marketing_sms_consent_at' => null]),
            $this->texter('NoPhone', ['phone' => null]),
            $this->texter('Landline', ['phone' => '0117 496 0000']),
            $this->texter('Excluded', ['self_excluded_until' => now()->addMonths(6)]),
            $this->texter('OnBreak', ['cool_off_until' => now()->addDays(7)]),
            $this->texter('OnHold', ['on_hold_at' => now()]),
            $this->texter('Closed', ['closed_at' => now()]),
            $this->texter('Young', ['date_of_birth' => now()->subYears(17)->toDateString()]),
            $this->texter('Staff', ['is_staff' => true]),
        ] as $notTexted) {
            $this->assertNotNull($notTexted->id);
        }
        $admin = $this->admin();
        $admin->forceFill(['phone' => '07700900999', 'marketing_sms' => true])->save();

        ['rows' => $rows, 'skipped' => $skipped] = SmsAudience::rows();
        $this->assertSame(['Alice', 'Bea'], array_column($rows, 0));
        $this->assertSame([UkMobile::normalise($in->phone), UkMobile::normalise($old->phone)], array_column($rows, 1));
        $this->assertSame('2026-11-20 18:30', $rows[0][2]); // UK time
        $this->assertSame(1, $skipped); // the landline: opted in, but not a number an SMS tool can text
    }

    public function test_the_admin_downloads_it_and_only_counts_are_logged(): void
    {
        $alice = $this->texter('Alice', ['phone' => '07700 900123']);
        $this->texter('=cmd', ['phone' => '07700 900456']); // a name a spreadsheet would run as a formula

        $admin = $this->signInAdmin();
        Livewire::test(ListUsers::class)->assertOk()
            ->mountAction('smsExport')->assertMountedActionModalSee('can be texted: 2')
            ->callMountedAction()->assertFileDownloaded('sms-list-'.now('Europe/London')->format('Y-m-d').'.csv');

        $log = AdminAction::query()->where('action', 'players.sms_exported')->sole();
        $this->assertSame($admin->id, $log->admin_id);
        $this->assertSame(['players' => 2, 'skippedInvalidNumbers' => 0], $log->detail);
        $this->assertStringNotContainsString('7700', json_encode($log->toArray())); // never a number or a name in the log
        $this->assertStringNotContainsString($alice->first_name, json_encode($log->toArray()));

        ob_start();
        (new ListUsers)->smsCsv()->sendContent();
        $file = (string) ob_get_clean();
        $this->assertStringContainsString("\"First Name\",Mobile,\"Agreed On (UK time)\"\n", $file);
        $this->assertStringContainsString("Alice,+447700900123,\"2026-11-20 18:30\"\n", $file); // the number kept as +44, not made text
        $this->assertStringContainsString("'=cmd,+447700900456", $file); // a formula-looking name is made plain text
    }
}
