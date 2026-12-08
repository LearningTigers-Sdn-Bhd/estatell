<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A saved view keeps more than one booking source. The one source of each view moves to the new table.
     * See docs/12-reservations/18-list-views.md#phase-3-saved-views.
     */
    public function up(): void
    {
        Schema::create('reservation_view_booking_sources', function (Blueprint $table) {
            $table->foreignId('reservation_view_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_source_id')->constrained()->cascadeOnDelete();

            $table->primary(['reservation_view_id', 'booking_source_id']);
        });

        DB::statement('INSERT INTO reservation_view_booking_sources (reservation_view_id, booking_source_id) SELECT id, booking_source_id FROM reservation_views WHERE booking_source_id IS NOT NULL');

        Schema::table('reservation_views', function (Blueprint $table) {
            $table->dropConstrainedForeignId('booking_source_id');
        });
    }

    /**
     * A view with more than one source keeps the one with the lowest id.
     */
    public function down(): void
    {
        Schema::table('reservation_views', function (Blueprint $table) {
            $table->foreignId('booking_source_id')->nullable()->constrained('booking_sources')->nullOnDelete();
        });

        DB::statement('UPDATE reservation_views SET booking_source_id = (SELECT min(booking_source_id) FROM reservation_view_booking_sources WHERE reservation_view_id = reservation_views.id)');

        Schema::dropIfExists('reservation_view_booking_sources');
    }
};
