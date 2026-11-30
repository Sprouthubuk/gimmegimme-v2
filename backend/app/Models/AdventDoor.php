<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One Advent Calendar door (docs/advent-calendar.md). Its reward can't change once anyone has opened it. */
class AdventDoor extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['year' => 'integer', 'day' => 'integer', 'reward_pence' => 'integer'];

    protected static function booted(): void
    {
        static::updating(function (AdventDoor $d) {
            if ($d->isDirty(['reward_pence', 'day', 'year']) && $d->opens()->exists()) {
                throw new \DomainException('This door has been opened, so its reward can’t change.');
            }
        });
        static::deleting(fn () => throw new \DomainException('Advent doors aren’t deleted.'));
    }

    public function opens(): HasMany
    {
        return $this->hasMany(AdventOpen::class);
    }
}
