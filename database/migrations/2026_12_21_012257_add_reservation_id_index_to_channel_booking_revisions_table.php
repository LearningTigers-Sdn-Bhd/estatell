<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Channel Manager only charge reads each reservation's newest OTA message in one query. See
 * docs/30-commission-fees/07-channel-manager-only-price.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channel_booking_revisions', function (Blueprint $table) {
            $table->index('reservation_id');
        });
    }

    public function down(): void
    {
        Schema::table('channel_booking_revisions', function (Blueprint $table) {
            $table->dropIndex(['reservation_id']);
        });
    }
};
