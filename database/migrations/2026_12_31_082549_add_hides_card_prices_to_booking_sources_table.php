<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A booking from this source prints no prices on its registration card. See docs/16-registration/01-card-fields.md. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_sources', function (Blueprint $table): void {
            $table->boolean('hides_card_prices')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('booking_sources', fn (Blueprint $table) => $table->dropColumn('hides_card_prices'));
    }
};
