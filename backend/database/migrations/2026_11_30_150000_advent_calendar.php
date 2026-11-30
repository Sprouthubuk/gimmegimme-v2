<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Advent Calendar (owner, 30 Nov 2026; docs/advent-calendar.md): 24 doors a year, one opens each UK day from 1 to 24 Dec,
 * each the same set ticket credit for every player (no draw, no purchase). Opening is App\Services\Advent::open only, once
 * per player per door, paid to the bonus balance with an expiry (reference advent:{year}:{day}:{user}).
 * The feature stays off (setting feature_advent) until an admin switches it on; this only writes the 2026 doors.
 */
return new class extends Migration
{
    /** day => [title, reward in pence]: £6.10 at most per player over the 24 days */
    private const DOORS_2026 = [
        1 => ['Ho Ho Ho!', 25], 2 => ['Sleigh It Again', 10], 3 => ['Tinsel Time', 10], 4 => ['Yule Love This', 20],
        5 => ['Draw Night Treat', 50], 6 => ['Jingle All The Way', 10], 7 => ['Mince Pie Monday', 10], 8 => ['Elf Help', 20],
        9 => ['Snow Joke', 10], 10 => ['Pudding Power', 25], 11 => ['Fairy Lights', 10], 12 => ['Twelve Days Of Gimme', 100],
        13 => ['Sprout Surprise', 10], 14 => ['Cracker Jack', 20], 15 => ['Hot Chocolate', 10], 16 => ['Stocking Filler', 25],
        17 => ['Frosty Friday Eve', 10], 18 => ['Gift Wrapped', 20], 19 => ['Big Draw Day', 50], 20 => ['Snowball Fight', 10],
        21 => ['Shortest Day', 25], 22 => ['Nearly There', 10], 23 => ['Christmas Eve Eve', 20], 24 => ['Christmas Eve', 100],
    ];

    public function up(): void
    {
        Schema::create('advent_doors', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('year');
            $t->unsignedTinyInteger('day');
            $t->string('title', 60);
            $t->unsignedInteger('reward_pence')->default(0);
            $t->string('message', 200)->nullable();
            $t->timestamps();
            $t->unique(['year', 'day']);
        });
        Schema::create('advent_opens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('advent_door_id')->constrained('advent_doors');
            $t->foreignId('user_id')->constrained('users');
            $t->unsignedInteger('reward_pence');
            $t->timestamp('opened_at');
            $t->unique(['advent_door_id', 'user_id']);
            $t->index(['user_id', 'opened_at']);
        });
        $now = now();
        DB::table('advent_doors')->insert(array_map(fn ($day, $d) => [
            'year' => 2026, 'day' => $day, 'title' => $d[0], 'reward_pence' => $d[1], 'created_at' => $now, 'updated_at' => $now,
        ], array_keys(self::DOORS_2026), self::DOORS_2026));
    }

    public function down(): void
    {
        Schema::dropIfExists('advent_opens');
        Schema::dropIfExists('advent_doors');
    }
};
