<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * Owner, 30 Nov 2026: create The Great Sprout Hunt as a DRAFT on the next deploy (Forge's Commands box wouldn't run
 * `gimme:sprout-hunt-draft`). Nothing goes on sale: an admin still adds the picture and publishes. Skipped in tests,
 * after its closing time and when it already exists (the command checks), so it's safe on every deploy and laptop.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing') || now()->greaterThanOrEqualTo('2026-12-20 19:00:00')) {
            return;
        }
        Artisan::call('gimme:sprout-hunt-draft', ['--closes' => '2026-12-20 20:00']);
    }

    public function down(): void {}
};
