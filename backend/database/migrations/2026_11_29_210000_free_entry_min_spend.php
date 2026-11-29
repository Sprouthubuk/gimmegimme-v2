<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spend to unlock (owner, 29 Nov 2026; docs/free-entry.md): a free-to-enter competition can need a minimum spend on
 * tickets, counted from when it opens. Empty = no minimum. Postal entry never needs it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $t) {
            $t->unsignedInteger('min_spend_pence')->nullable()->after('is_free');
        });
    }

    public function down(): void
    {
        Schema::table('competitions', function (Blueprint $t) {
            $t->dropColumn('min_spend_pence');
        });
    }
};
