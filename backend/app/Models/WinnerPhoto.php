<?php

namespace App\Models;

use App\Support\PictureSizes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * A photo of a real winner (docs/winner-photos.md). Made only through App\Support\WinnerPhotos from a win that
 * exists; shown only when published with the winner's consent recorded.
 */
class WinnerPhoto extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['won_at' => 'datetime', 'consent_at' => 'datetime', 'consent_given' => 'boolean', 'published' => 'boolean'];
    }

    /** @param Builder<WinnerPhoto> $q */
    public function scopeShown(Builder $q): Builder
    {
        return $q->where('published', true)->where('consent_given', true)->orderBy('sort')->orderByDesc('won_at')->orderByDesc('id');
    }

    protected static function booted(): void
    {
        // Phone photos can carry where they were taken: never publish a file as uploaded (WinnerPhotos::process).
        static::saving(function (WinnerPhoto $p) {
            if (! $p->consent_given) {
                $p->published = false;
            }
        });
        static::saved(fn (WinnerPhoto $p) => $p->wasChanged('image') || $p->wasRecentlyCreated ? PictureSizes::make($p->image) : null);
        static::deleted(function (WinnerPhoto $p) {
            $disk = Storage::disk('public');
            $disk->delete(array_merge([$p->image], array_map(fn ($w) => PictureSizes::path($p->image, $w), PictureSizes::WIDTHS)));
        });
    }
}
