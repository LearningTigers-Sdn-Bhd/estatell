<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The detail level replaces the Nightly breakdown switch on the booking summary. A property with the switch on
     * gets Detailed, the others Standard, so every booking summary prints as before. The invoices keep their own
     * switch on print_settings. See docs/12-reservations/08-booking-summary.md#detail-level.
     */
    public function up(): void
    {
        Schema::table('booking_summary_settings', function (Blueprint $table) {
            $table->string('detail_level')->default('standard');
        });

        DB::statement("UPDATE booking_summary_settings SET detail_level = CASE WHEN nightly_breakdown THEN 'detailed' ELSE 'standard' END");
        DB::statement("ALTER TABLE booking_summary_settings ADD CONSTRAINT booking_summary_settings_detail_level_check CHECK (detail_level IN ('summary', 'standard', 'detailed'))");

        Schema::table('booking_summary_settings', function (Blueprint $table) {
            $table->dropColumn('nightly_breakdown');
        });
    }

    /**
     * Reverse the migrations. Summary goes back to the switch off.
     */
    public function down(): void
    {
        Schema::table('booking_summary_settings', function (Blueprint $table) {
            $table->boolean('nightly_breakdown')->default(false);
        });

        DB::statement("UPDATE booking_summary_settings SET nightly_breakdown = (detail_level = 'detailed')");
        DB::statement('ALTER TABLE booking_summary_settings DROP CONSTRAINT booking_summary_settings_detail_level_check');

        Schema::table('booking_summary_settings', function (Blueprint $table) {
            $table->dropColumn('detail_level');
        });
    }
};
