<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Winner photos (owner, 4 Dec 2026; docs/winner-photos.md): a photo of a real winner, picked from Verity's
 * winners or the old site's archive (`source` + `source_id`, one photo per win), shown on /winners and the
 * home page only with the winner's recorded consent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('winner_photos', function (Blueprint $t) {
            $t->id();
            $t->string('source', 16);                    // verity | archive
            $t->string('source_id', 64);
            $t->unique(['source', 'source_id']);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('competition_title');
            $t->string('competition_slug')->nullable();
            $t->string('prize_name');
            $t->unsignedInteger('value_pence')->default(0);
            $t->timestamp('won_at')->nullable();
            $t->string('display_name', 60);
            $t->string('town', 60)->nullable();
            $t->string('caption', 200)->nullable();
            $t->string('image');                         // public disk, re-encoded (no location data)
            $t->unsignedSmallInteger('width')->default(0);
            $t->unsignedSmallInteger('height')->default(0);
            $t->boolean('consent_given')->default(false);
            $t->string('consent_note', 200)->nullable();
            $t->foreignId('consent_recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('consent_at')->nullable();
            $t->boolean('published')->default(false);
            $t->integer('sort')->default(0);
            $t->timestamps();
            $t->index(['published', 'sort', 'won_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('winner_photos');
    }
};
