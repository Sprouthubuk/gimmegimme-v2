<?php

namespace App\Support;

use App\Models\ArchiveWinner;
use App\Models\Competition;
use App\Models\User;
use App\Models\WinnerPhoto;
use App\Services\DrawResults;
use App\Services\Fulfilment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Sprouthub\Verity\Models\Winner;

/**
 * Winner photos (owner, 4 Dec 2026; docs/winner-photos.md). A photo is only ever attached to a win that exists:
 * one of Verity's winners (draw or instant, never a held result) or a winner from the old site's archive. The
 * prize, competition and date are copied from that win, never typed. Uploaded files are re-encoded before they
 * go public, so a phone photo's location and camera details never leave the admin.
 */
final class WinnerPhotos
{
    /** @return array<string, string> "verity:12" => "Sarah S. · £500 Tax-Free Cash · Win £500 Tax Free Cash · 5 Dec 2026" */
    public static function options(?string $search = null, int $limit = 50): array
    {
        $taken = WinnerPhoto::query()->get(['source', 'source_id'])->map(fn ($p) => $p->source.':'.$p->source_id)->flip();
        $out = [];
        // A draw result still held for the live reveal isn't out yet (DrawResults); instant wins are out when won.
        $held = DrawResults::heldRefs();
        $q = Reports::winsQuery()->where(fn ($x) => $x->where('w.type', '!=', 'main')->orWhereNotIn('vc.ref', $held))->limit($limit);
        if ($search !== null && trim($search) !== '') {
            $like = '%'.trim($search).'%';
            $q->where(fn ($w) => $w->where('users.first_name', 'like', $like)->orWhere('users.last_name', 'like', $like)
                ->orWhere('vc.title', 'like', $like)->orWhere('w.prize_name', 'like', $like));
        }
        foreach ($q->get() as $w) {
            $key = 'verity:'.$w->id;
            if (! isset($taken[$key]) && $w->user_id) {
                $out[$key] = trim($w->first_name.' '.$w->last_name).' · '.$w->prize_name.' · '.$w->competition.' · '.Carbon::parse($w->created_at)->timezone('Europe/London')->format('j M Y');
            }
        }
        $a = ArchiveWinner::query()->with('competition:id,title')->orderByDesc('won_at')->limit($limit);
        if ($search !== null && trim($search) !== '') {
            $like = '%'.trim($search).'%';
            $a->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('prize_name', 'like', $like)->orWhereHas('competition', fn ($c) => $c->where('title', 'like', $like)));
        }
        foreach ($a->get() as $w) {
            $key = 'archive:'.$w->id;
            if (! isset($taken[$key])) {
                $out[$key] = $w->name.' · '.$w->prize_name.' · '.($w->competition->title ?? '').' · old site'.($w->won_at ? ' · '.$w->won_at->timezone('Europe/London')->format('j M Y') : '');
            }
        }

        return $out;
    }

    public static function label(string $key): ?string
    {
        $win = self::resolve($key);

        return $win ? $win['display_name'].' · '.$win['prize_name'].' · '.$win['competition_title'] : null;
    }

    /**
     * What a photo copies from its win, or null when the key isn't a real, shown win.
     *
     * @return array{source: string, source_id: string, user_id: ?int, competition_title: string, competition_slug: ?string, prize_name: string, value_pence: int, won_at: mixed, display_name: string, town: ?string}|null
     */
    public static function resolve(string $key): ?array
    {
        [$source, $id] = array_pad(explode(':', $key, 2), 2, '');
        if ($source === 'verity' && ctype_digit($id)) {
            $w = Winner::query()->with('competition')->where('status', 'active')->find((int) $id);
            if (! $w || ($w->type === 'main' && in_array($w->competition->ref, DrawResults::heldRefs(), true))) {
                return null;
            }
            $userId = Fulfilment::userIdFromOwner((string) $w->owner_ref);
            $user = $userId ? User::query()->find($userId) : null;
            if (! $user) {
                return null; // postal entrants and closed accounts aren't pictured
            }
            $c = Competition::query()->where('verity_ref', $w->competition->ref)->first(['slug', 'title']);

            return [
                'source' => 'verity', 'source_id' => (string) $w->id, 'user_id' => $user->id,
                'competition_title' => $c?->title ?? $w->competition->title, 'competition_slug' => $c?->slug,
                'prize_name' => PrizeNames::forWinner($w), 'value_pence' => (int) $w->prize_value_pence, 'won_at' => $w->created_at,
                'display_name' => trim($user->first_name.' '.mb_substr((string) $user->last_name, 0, 1).'.'), 'town' => null,
            ];
        }
        if ($source === 'archive' && ctype_digit($id)) {
            $w = ArchiveWinner::query()->with('competition')->find((int) $id);
            if (! $w) {
                return null;
            }

            return [
                'source' => 'archive', 'source_id' => (string) $w->id, 'user_id' => null,
                'competition_title' => (string) $w->competition?->title, 'competition_slug' => null,
                'prize_name' => $w->prize_name, 'value_pence' => (int) $w->value_pence, 'won_at' => $w->won_at,
                'display_name' => $w->name, 'town' => $w->town,
            ];
        }

        return null;
    }

    /**
     * Turns an upload (private disk) into the public picture: turned the right way up, at most 2000px wide, saved
     * as a fresh JPEG so no location or camera details survive. The upload itself is deleted.
     *
     * @return array{image: string, width: int, height: int}
     */
    public static function process(string $upload): array
    {
        $local = Storage::disk('local');
        if (! $local->exists($upload)) {
            throw new RuntimeException('The photo upload has gone; please upload it again.');
        }
        $bytes = $local->get($upload);
        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            throw new RuntimeException('That file isn’t a photo we can read (use JPG, PNG or WebP).');
        }
        $orientation = 1;
        if (function_exists('exif_read_data')) {
            $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
            $orientation = (int) ($exif['Orientation'] ?? 1);
        }
        $img = match ($orientation) {
            3 => imagerotate($img, 180, 0),
            6 => imagerotate($img, -90, 0),
            8 => imagerotate($img, 90, 0),
            default => $img,
        };
        if (imagesx($img) > 2000) {
            $img = imagescale($img, 2000, -1, IMG_BICUBIC);
        }
        $w = imagesx($img);
        $h = imagesy($img);
        ob_start();
        imagejpeg($img, null, 85);
        $jpeg = (string) ob_get_clean();
        imagedestroy($img);
        $path = 'winners/'.Str::lower((string) Str::ulid()).'.jpg';
        Storage::disk('public')->put($path, $jpeg);
        $local->delete($upload);

        return ['image' => $path, 'width' => $w, 'height' => $h];
    }

    /** One photo as the site shows it. */
    public static function present(WinnerPhoto $p): array
    {
        return [
            'id' => (string) $p->id,
            ...PictureSizes::fields($p->image, '/storage/'.$p->image),
            'width' => (int) $p->width, 'height' => (int) $p->height,
            'name' => $p->display_name, 'town' => $p->town, 'caption' => $p->caption,
            'prizeName' => $p->prize_name, 'competitionTitle' => $p->competition_title, 'competitionSlug' => $p->competition_slug,
            'at' => $p->won_at?->toIso8601ZuluString(),
        ];
    }
}
