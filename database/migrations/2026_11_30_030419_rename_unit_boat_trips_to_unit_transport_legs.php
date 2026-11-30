<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Boat trips become legs: one room travelling one way, by boat now and by road next. The tables are renamed, so every
 * id and reference stays. See docs/24-transportation/07-transportation.md#data-migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('unit_boat_trips', 'unit_transport_legs');
        Schema::rename('boat_trip_add_ons', 'unit_transport_leg_add_ons');
    }

    public function down(): void
    {
        Schema::rename('unit_transport_leg_add_ons', 'boat_trip_add_ons');
        Schema::rename('unit_transport_legs', 'unit_boat_trips');
    }
};
