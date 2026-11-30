<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A leg says how it travels (`mode`: boat for every row today, road when land transfers join) apart from how it is
 * charged (`charge_type`, the old boat `mode`). A unit has one leg per mode and direction. See
 * docs/24-transportation/07-transportation.md#data-model.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unit_transport_legs', function (Blueprint $table) {
            $table->renameColumn('mode', 'charge_type');
        });

        DB::statement('ALTER TABLE unit_transport_legs RENAME CONSTRAINT unit_boat_trips_mode_check TO unit_transport_legs_charge_type_check');

        Schema::table('unit_transport_legs', function (Blueprint $table) {
            $table->string('mode', 10)->default('boat')->after('reservation_unit_id');
            $table->dropUnique('unit_boat_trips_reservation_unit_id_direction_unique');
            $table->unique(['reservation_unit_id', 'mode', 'direction']);
        });

        DB::statement('ALTER TABLE unit_transport_legs ALTER COLUMN mode DROP DEFAULT');
        DB::statement("ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_mode_check CHECK (mode IN ('boat', 'road'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE unit_transport_legs DROP CONSTRAINT unit_transport_legs_mode_check');

        Schema::table('unit_transport_legs', function (Blueprint $table) {
            $table->dropUnique(['reservation_unit_id', 'mode', 'direction']);
            $table->dropColumn('mode');
            $table->unique(['reservation_unit_id', 'direction'], 'unit_boat_trips_reservation_unit_id_direction_unique');
        });

        DB::statement('ALTER TABLE unit_transport_legs RENAME CONSTRAINT unit_transport_legs_charge_type_check TO unit_boat_trips_mode_check');

        Schema::table('unit_transport_legs', function (Blueprint $table) {
            $table->renameColumn('charge_type', 'mode');
        });
    }
};
