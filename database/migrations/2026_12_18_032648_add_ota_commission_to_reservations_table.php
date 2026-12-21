<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The commission the OTA charges on a channel booking, as the OTA sends it (Booking.com and Airbnb). Null when the
     * booking did not come from an OTA, or the OTA does not send it. See docs/21-channels/05-booking-ingestion.md.
     */
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->decimal('ota_commission', 12, 2)->nullable()->after('external_reference');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn('ota_commission');
        });
    }
};
