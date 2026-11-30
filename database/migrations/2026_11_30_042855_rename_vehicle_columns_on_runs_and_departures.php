<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Runs and departures name their vehicle after the shared table, for boats and vans alike: `boat_id` becomes
 * `vehicle_id` on runs and `default_boat_id` becomes `default_vehicle_id` on departures. Keys and CHECKs follow the
 * column. See docs/24-transportation/07-transportation.md#data-model.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transport_runs', fn (Blueprint $table) => $table->renameColumn('boat_id', 'vehicle_id'));
        Schema::table('transport_departures', fn (Blueprint $table) => $table->renameColumn('default_boat_id', 'default_vehicle_id'));
    }

    public function down(): void
    {
        Schema::table('transport_departures', fn (Blueprint $table) => $table->renameColumn('default_vehicle_id', 'default_boat_id'));
        Schema::table('transport_runs', fn (Blueprint $table) => $table->renameColumn('vehicle_id', 'boat_id'));
    }
};
