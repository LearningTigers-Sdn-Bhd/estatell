<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The rate plan a booking on an OTA rate that is not mapped at the channel manager is saved on, for example Agoda's
     * Dynamic Rates plan. Null refuses such bookings. See docs/21-channels/05-booking-ingestion.md.
     */
    public function up(): void
    {
        Schema::table('channel_connections', function (Blueprint $table) {
            $table->foreignId('unmapped_rate_plan_id')->nullable()->after('settings')->constrained('rate_plans')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('channel_connections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unmapped_rate_plan_id');
        });
    }
};
