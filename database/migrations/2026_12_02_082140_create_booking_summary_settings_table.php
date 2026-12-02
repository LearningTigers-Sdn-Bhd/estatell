<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The booking summary gets its own switches, copied from the print settings it shared with the invoices, so every
     * booking summary prints as before. The cancellation policy switch was the booking summary's only, so it moves.
     * See docs/12-reservations/08-booking-summary.md#settings.
     */
    public function up(): void
    {
        Schema::create('booking_summary_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('show_unit_on_lines')->default(true);
            $table->boolean('nightly_breakdown')->default(false);
            $table->boolean('tax_breakdown')->default(true);
            $table->boolean('show_amount_in_words')->default(false);
            $table->boolean('show_cancellation_policy')->default(true);
            $table->boolean('show_payment_details')->default(true);
            $table->timestamps();
        });

        DB::statement('
            INSERT INTO booking_summary_settings
                (property_id, show_unit_on_lines, nightly_breakdown, tax_breakdown, show_amount_in_words,
                 show_cancellation_policy, show_payment_details, created_at, updated_at)
            SELECT property_id, show_unit_on_lines, nightly_breakdown, tax_breakdown, show_amount_in_words,
                   show_cancellation_policy, true, NOW(), NOW()
            FROM print_settings
        ');

        Schema::table('print_settings', function (Blueprint $table) {
            $table->dropColumn('show_cancellation_policy');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('print_settings', function (Blueprint $table) {
            $table->boolean('show_cancellation_policy')->default(true);
        });

        DB::statement('
            UPDATE print_settings SET show_cancellation_policy = booking_summary_settings.show_cancellation_policy
            FROM booking_summary_settings WHERE booking_summary_settings.property_id = print_settings.property_id
        ');

        Schema::dropIfExists('booking_summary_settings');
    }
};
