<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Klaviyo (owner, 2 Dec 2026; docs/klaviyo.md): what the site has told Klaviyo, so `gimme:klaviyo-sync` only sends changes.
 * klaviyo_profiles: one row per player ever subscribed (email as sent, subscribed or not). klaviyo_orders: paid ticket
 * orders sent as "Placed Order" events, once each. No personal detail is stored here beyond the email Klaviyo already has.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('klaviyo_profiles', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained('users');
            $t->string('email');
            $t->boolean('subscribed')->default(false);
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
        });
        Schema::create('klaviyo_orders', function (Blueprint $t) {
            $t->foreignUlid('order_id')->primary()->constrained('orders');
            $t->string('status', 12)->default('ready'); // ready | sent | failed
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->string('last_error', 200)->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('klaviyo_orders');
        Schema::dropIfExists('klaviyo_profiles');
    }
};
