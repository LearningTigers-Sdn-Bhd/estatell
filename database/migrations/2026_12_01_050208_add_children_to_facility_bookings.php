<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How many of a Person booking's `quantity` are children. Adults are `quantity - children`, so the head count stays
     * one fact. An Item booking keeps 0, and so do bookings made before this. See
     * docs/33-facilities/04-facility-bookings.md#adults-and-children.
     */
    public function up(): void
    {
        Schema::table('facility_bookings', function (Blueprint $table) {
            $table->unsignedInteger('children')->default(0)->after('quantity');
        });

        DB::statement('ALTER TABLE facility_bookings ADD CONSTRAINT facility_bookings_children_check CHECK (children >= 0 AND children <= quantity)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE facility_bookings DROP CONSTRAINT IF EXISTS facility_bookings_children_check');

        Schema::table('facility_bookings', function (Blueprint $table) {
            $table->dropColumn('children');
        });
    }
};
