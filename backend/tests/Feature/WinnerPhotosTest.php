<?php

namespace Tests\Feature;

use App\Filament\Resources\WinnerPhotos\Pages\CreateWinnerPhoto;
use App\Filament\Resources\WinnerPhotos\Pages\ListWinnerPhotos;
use App\Models\AdminAction;
use App\Models\ArchiveCompetition;
use App\Models\WinnerPhoto;
use App\Services\DrawResults;
use App\Support\WinnerPhotos;
use Filament\Actions\DeleteAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Sprouthub\Verity\Facades\Verity;
use Sprouthub\Verity\Models\Winner;
use Tests\TestCase;

/**
 * Winner photos (owner, 4 Dec 2026; docs/winner-photos.md): only ever of a real win, only shown with the winner's
 * consent, and never with the location or camera details a phone photo carries.
 */
class WinnerPhotosTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
    }

    /** Sarah wins £15 instantly on every ticket she buys. */
    private function aWin(): array
    {
        $u = $this->player(['first_name' => 'Sarah', 'last_name' => 'Smith']);
        $this->topUp($u, 1000);
        $c = $this->competition('instant', ['title' => 'Win Christmas Cash', 'slug' => 'xmas-cash', 'max_tickets' => 5, 'max_per_person' => 5, 'price_pence' => 100],
            [['£15 Cash', 1500, 5, 'site_credit']]);
        $this->actingAs($u)->postJson('/api/checkout', ['lines' => [['competitionId' => $c->id, 'quantity' => 1]], 'payWith' => 'wallet', 'useWallet' => true,
            'requestId' => (string) Str::uuid()])->assertCreated();

        return [$u, Winner::query()->where('owner_ref', 'user:'.$u->id)->firstOrFail(), $c];
    }

    /** A real JPEG carrying an Exif block with a "GPS" marker, as a phone photo would. */
    private function phonePhoto(): UploadedFile
    {
        $img = imagecreatetruecolor(400, 300);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 45, 170));
        ob_start();
        imagejpeg($img);
        $jpeg = (string) ob_get_clean();
        $payload = "Exif\0\0".'GPSLatitude 51.4545 Bristol';
        $app1 = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

        return UploadedFile::fake()->createWithContent('IMG_0420.jpg', substr($jpeg, 0, 2).$app1.substr($jpeg, 2));
    }

    public function test_only_real_published_wins_can_be_picked_and_everything_about_the_win_comes_from_it(): void
    {
        [$u, $w, $c] = $this->aWin();
        $old = ArchiveCompetition::query()->create(['legacy_id' => 'old-1', 'slug' => 'old-cash', 'title' => 'Old £250 Cash', 'kind' => 'draw', 'price_pence' => 99]);
        $ow = $old->winners()->create(['legacy_id' => 'old-w1', 'kind' => 'main', 'name' => 'Abbie F.', 'town' => 'Barrow', 'prize_name' => '£250 Cash', 'value_pence' => 25000]);

        $options = WinnerPhotos::options();
        $this->assertArrayHasKey('verity:'.$w->id, $options);
        $this->assertStringContainsString('Sarah Smith · £15 Cash · Win Christmas Cash', $options['verity:'.$w->id]);
        $this->assertArrayHasKey('archive:'.$ow->id, $options);
        $this->assertSame(['verity:'.$w->id], array_keys(WinnerPhotos::options('Sarah')));

        $win = WinnerPhotos::resolve('verity:'.$w->id);
        $this->assertSame(['verity', $u->id, 'Win Christmas Cash', 'xmas-cash', '£15 Cash', 1500, 'Sarah S.'],
            [$win['source'], $win['user_id'], $win['competition_title'], $win['competition_slug'], $win['prize_name'], $win['value_pence'], $win['display_name']]);
        $this->assertSame(['Abbie F.', 'Barrow'], [WinnerPhotos::resolve('archive:'.$ow->id)['display_name'], WinnerPhotos::resolve('archive:'.$ow->id)['town']]);
        foreach (['verity:999999', 'archive:999999', 'made-up', 'verity:abc', ''] as $fake) {
            $this->assertNull(WinnerPhotos::resolve($fake), $fake);
        }
    }

    public function test_a_draw_winner_held_for_the_live_reveal_cant_be_pictured_until_published(): void
    {
        $c = $this->competition('draw', ['slug' => 'cash-flash', 'closes_at' => now()->addMinutes(30), 'max_tickets' => 100, 'max_per_person' => 100,
            'price_pence' => 10, 'end_prize_name' => '£5 Cash', 'end_prize_value_pence' => 500, 'end_prize_count' => 1, 'end_prize_type' => 'site_credit']);
        $u = $this->player();
        $this->topUp($u, 1000);
        $this->actingAs($u)->postJson('/api/checkout', ['lines' => [['competitionId' => $c->id, 'quantity' => 5]], 'payWith' => 'wallet', 'useWallet' => true,
            'requestId' => (string) Str::uuid()])->assertCreated();
        Carbon::setTestNow(now()->addMinutes(31));
        Verity::close($c->verity_ref);
        Carbon::setTestNow(now()->addMinutes(5));
        Verity::draw($c->verity_ref);
        $w = Winner::query()->where('type', 'main')->sole();

        $this->assertArrayNotHasKey('verity:'.$w->id, WinnerPhotos::options());
        $this->assertNull(WinnerPhotos::resolve('verity:'.$w->id));
        app(DrawResults::class)->publish($c->refresh(), $this->admin(), 'admin');
        $this->assertArrayHasKey('verity:'.$w->id, WinnerPhotos::options());
    }

    public function test_the_admin_adds_a_photo_with_consent_and_the_site_never_gets_the_phone_details(): void
    {
        [$u, $w] = $this->aWin();
        $admin = $this->admin();
        $this->actingAs($admin, 'web');

        // No consent ticked: nothing saved.
        Livewire::test(CreateWinnerPhoto::class)->fillForm(['win' => 'verity:'.$w->id, 'upload' => $this->phonePhoto(), 'display_name' => 'Sarah S.',
            'consent_given' => false, 'consent_note' => 'x'])->call('create')->assertHasFormErrors(['consent_given']);
        // Not a real win: nothing saved.
        Livewire::test(CreateWinnerPhoto::class)->fillForm(['win' => 'verity:999999', 'upload' => $this->phonePhoto(), 'display_name' => 'Made Up',
            'consent_given' => true, 'consent_note' => 'x'])->call('create')->assertHasErrors();
        $this->assertSame(0, WinnerPhoto::query()->count());

        Livewire::test(CreateWinnerPhoto::class)->fillForm(['win' => 'verity:'.$w->id, 'upload' => $this->phonePhoto(), 'display_name' => 'Sarah S.', 'town' => 'Bristol',
            'caption' => 'Treating the kids!', 'consent_given' => true, 'consent_note' => 'Said yes on WhatsApp, 4 Dec', 'published' => true])
            ->call('create')->assertHasNoFormErrors();

        $p = WinnerPhoto::query()->sole();
        $this->assertSame(['verity', (string) $w->id, '£15 Cash', 1500, true, true, $admin->id], [$p->source, $p->source_id, $p->prize_name, $p->value_pence, $p->consent_given, $p->published, $p->consent_recorded_by]);
        $this->assertSame([400, 300], [$p->width, $p->height]);
        $public = Storage::disk('public')->get($p->image);
        $this->assertStringNotContainsString('Exif', $public);
        $this->assertStringNotContainsString('GPSLatitude', $public);
        $this->assertSame([], Storage::disk('local')->allFiles('winner-photo-uploads')); // the upload itself is gone
        $this->assertTrue(Storage::disk('public')->exists('variants/'.pathinfo($p->image, PATHINFO_DIRNAME).'/'.pathinfo($p->image, PATHINFO_FILENAME).'-400.webp'));
        $this->assertTrue(AdminAction::query()->where('action', 'winner_photo.added')->exists());

        // One photo per win: it drops out of the list.
        $this->assertArrayNotHasKey('verity:'.$w->id, WinnerPhotos::options());

        // Deleting it (a winner changed their mind) removes the files too.
        Livewire::test(ListWinnerPhotos::class)->callTableAction(DeleteAction::class, $p);
        $this->assertSame(0, WinnerPhoto::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles('winners'));
    }

    public function test_the_site_shows_only_published_photos_with_consent(): void
    {
        [$u, $w, $c] = $this->aWin();
        $base = ['source' => 'verity', 'competition_title' => 'Win Christmas Cash', 'competition_slug' => 'xmas-cash', 'prize_name' => '£15 Cash',
            'value_pence' => 1500, 'won_at' => now(), 'display_name' => 'Sarah S.', 'image' => 'winners/a.jpg', 'width' => 400, 'height' => 300, 'consent_note' => 'ok'];
        WinnerPhoto::query()->create([...$base, 'source_id' => '1', 'town' => 'Bristol', 'caption' => 'Yay', 'consent_given' => true, 'published' => true]);
        WinnerPhoto::query()->create([...$base, 'source_id' => '2', 'consent_given' => true, 'published' => false]);
        $sneaky = WinnerPhoto::query()->create([...$base, 'source_id' => '3', 'consent_given' => false, 'published' => true]);
        $this->assertFalse($sneaky->refresh()->published); // never shown without consent

        $rows = $this->getJson('/api/winners/photos')->assertOk()->json('data');
        $this->assertCount(1, $rows);
        $this->assertSame(['Sarah S.', 'Bristol', 'Yay', '£15 Cash', 'Win Christmas Cash', 'xmas-cash', '/storage/winners/a.jpg', 400, 300],
            [$rows[0]['name'], $rows[0]['town'], $rows[0]['caption'], $rows[0]['prizeName'], $rows[0]['competitionTitle'], $rows[0]['competitionSlug'], $rows[0]['image'], $rows[0]['width'], $rows[0]['height']]);
        $this->assertArrayNotHasKey('consent_note', $rows[0]);
        $this->assertArrayNotHasKey('userId', $rows[0]);
    }

    public function test_the_winners_wall_shows_every_draw_winner_with_their_photo_or_none_and_instant_wins_only_with_a_photo(): void
    {
        [$u, $instant] = $this->aWin();
        $c = $this->competition('draw', ['title' => 'Win £500 Cash', 'slug' => 'cash-500', 'closes_at' => now()->addMinutes(30), 'max_tickets' => 100, 'max_per_person' => 100,
            'price_pence' => 10, 'end_prize_name' => '£500 Cash', 'end_prize_value_pence' => 50000, 'end_prize_count' => 1, 'end_prize_type' => 'site_credit']);
        $d = $this->player(['first_name' => 'Dan', 'last_name' => 'Jones']);
        $this->topUp($d, 1000);
        $this->actingAs($d)->postJson('/api/checkout', ['lines' => [['competitionId' => $c->id, 'quantity' => 5]], 'payWith' => 'wallet', 'useWallet' => true,
            'requestId' => (string) Str::uuid()])->assertCreated();
        \Illuminate\Support\Carbon::setTestNow(now()->addMinutes(31));
        Verity::close($c->verity_ref);
        \Illuminate\Support\Carbon::setTestNow(now()->addMinutes(5));
        Verity::draw($c->verity_ref);
        $main = Winner::query()->where('type', 'main')->sole();
        $old = ArchiveCompetition::query()->create(['legacy_id' => 'old-1', 'slug' => 'old-cash', 'title' => 'Old £250 Cash', 'kind' => 'draw', 'price_pence' => 99]);
        $old->winners()->create(['legacy_id' => 'old-w1', 'kind' => 'main', 'name' => 'Abbie F.', 'town' => 'Barrow', 'prize_name' => '£250 Cash', 'value_pence' => 25000, 'won_at' => now()->subYear()]);

        $wall = fn () => collect($this->getJson('/api/winners/wall')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame(['archive-1'], $wall()->keys()->all()); // the held draw and the photo-less instant win are left out

        app(DrawResults::class)->publish($c->refresh(), $this->admin(), 'admin');
        $w = $wall();
        $this->assertSame(['verity-'.$main->id, 'archive-1'], $w->keys()->all());
        $this->assertSame(['draw', 'Dan J.', '£500 Cash', 'Win £500 Cash', '/competitions/cash-500', null], [$w['verity-'.$main->id]['kind'], $w['verity-'.$main->id]['name'],
            $w['verity-'.$main->id]['prizeName'], $w['verity-'.$main->id]['competitionTitle'], $w['verity-'.$main->id]['competitionUrl'], $w['verity-'.$main->id]['photo']]);
        $this->assertSame(['previous', 'Abbie F.', 'Barrow', '/previous/old-cash'], [$w['archive-1']['kind'], $w['archive-1']['name'], $w['archive-1']['town'], $w['archive-1']['competitionUrl']]);

        // A photo of the instant win puts it on the wall, with the photo and the name the winner agreed to.
        WinnerPhoto::query()->create([...WinnerPhotos::resolve('verity:'.$instant->id), 'display_name' => 'Sarah from Bristol', 'image' => 'winners/s.jpg',
            'width' => 400, 'height' => 500, 'consent_given' => true, 'consent_note' => 'ok', 'published' => true]);
        $card = $wall()['verity-'.$instant->id];
        $this->assertSame(['instant', 'Sarah from Bristol', '/storage/winners/s.jpg', 400], [$card['kind'], $card['name'], $card['photo']['image'], $card['photo']['width']]);
    }
}
