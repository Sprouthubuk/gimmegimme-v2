<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A player opening one Advent Calendar door: written only by App\Services\Advent::open. */
class AdventOpen extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['opened_at' => 'datetime', 'reward_pence' => 'integer'];

    public function door(): BelongsTo
    {
        return $this->belongsTo(AdventDoor::class, 'advent_door_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
