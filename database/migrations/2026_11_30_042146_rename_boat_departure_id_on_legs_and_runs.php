<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Legs and runs name their departure after the shared table: `boat_departure_id` becomes `transport_departure_id`.
 * Keys, indexes and CHECKs follow the column. See docs/24-transportation/07-transportation.md#data-model.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['unit_transport_legs', 'transport_runs'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->renameColumn('boat_departure_id', 'transport_departure_id'));
        }
    }

    public function down(): void
    {
        foreach (['unit_transport_legs', 'transport_runs'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->renameColumn('transport_departure_id', 'boat_departure_id'));
        }
    }
};
