<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The tax columns of the proforma, off for every property until it turns them on.
     * See docs/12-reservations/08-booking-summary.md#tax-columns.
     */
    public function up(): void
    {
        Schema::table('booking_summary_settings', function (Blueprint $table) {
            $table->boolean('show_tax_columns')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('booking_summary_settings', function (Blueprint $table) {
            $table->dropColumn('show_tax_columns');
        });
    }
};
