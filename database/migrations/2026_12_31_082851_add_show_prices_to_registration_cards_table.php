<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The staff choice for one card. Null follows the booking's source. See docs/16-registration/01-card-fields.md. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registration_cards', function (Blueprint $table): void {
            $table->boolean('show_prices')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('registration_cards', fn (Blueprint $table) => $table->dropColumn('show_prices'));
    }
};
