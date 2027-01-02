<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `trip_id`: the trip this event is a day trip of. A guest who does not stay at the lodge that sells the tour has an
     * event there, on the trip's bill. See docs/09-packages/04-cross-property-packages.md#day-trips.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->foreignUuid('trip_id')->nullable()->index()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('trip_id');
        });
    }
};
