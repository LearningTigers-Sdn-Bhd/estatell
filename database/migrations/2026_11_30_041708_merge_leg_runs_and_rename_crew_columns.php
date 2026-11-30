<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every leg names its run in one column. A boat leg's `boat_sailing_id` moves into `transport_run_id` (null is still
 * the date's main sailing of its departure), and the crew tables name their columns after the shared tables. See
 * docs/24-transportation/07-transportation.md#data-model.
 */
return new class extends Migration
{
    public function up(): void
    {
        $onRuns = DB::table('unit_transport_legs')->whereNotNull('boat_sailing_id')->count()
            + DB::table('unit_transport_legs')->whereNotNull('transport_run_id')->count();

        DB::statement('ALTER TABLE unit_transport_legs DROP CONSTRAINT unit_transport_legs_shape_check');
        DB::statement("UPDATE unit_transport_legs SET transport_run_id = boat_sailing_id WHERE mode = 'boat'");

        throw_unless(
            DB::table('unit_transport_legs')->whereNotNull('transport_run_id')->count() === $onRuns,
            RuntimeException::class,
            'unit_transport_legs: a leg lost its run.',
        );

        Schema::table('unit_transport_legs', fn (Blueprint $table) => $table->dropColumn('boat_sailing_id'));

        DB::statement("ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_shape_check CHECK (
            (mode = 'road' AND transfer_route_id IS NOT NULL AND pickup_time IS NOT NULL)
            OR (mode = 'boat' AND transfer_route_id IS NULL AND pickup_time IS NULL AND flight_number IS NULL AND bags IS NULL))");

        Schema::table('transport_run_crew', function (Blueprint $table) {
            $table->renameColumn('boat_sailing_id', 'transport_run_id');
            $table->renameColumn('boat_crew_member_id', 'transport_crew_id');
        });

        Schema::table('transport_departure_crew', function (Blueprint $table) {
            $table->renameColumn('boat_departure_id', 'transport_departure_id');
            $table->renameColumn('boat_crew_member_id', 'transport_crew_id');
        });
    }

    public function down(): void
    {
        Schema::table('transport_departure_crew', function (Blueprint $table) {
            $table->renameColumn('transport_departure_id', 'boat_departure_id');
            $table->renameColumn('transport_crew_id', 'boat_crew_member_id');
        });

        Schema::table('transport_run_crew', function (Blueprint $table) {
            $table->renameColumn('transport_run_id', 'boat_sailing_id');
            $table->renameColumn('transport_crew_id', 'boat_crew_member_id');
        });

        DB::statement('ALTER TABLE unit_transport_legs DROP CONSTRAINT unit_transport_legs_shape_check');

        Schema::table('unit_transport_legs', function (Blueprint $table) {
            $table->foreignId('boat_sailing_id')->nullable()->after('boat_departure_id')->constrained('transport_runs')->nullOnDelete();
        });

        DB::statement("UPDATE unit_transport_legs SET boat_sailing_id = transport_run_id, transport_run_id = NULL WHERE mode = 'boat'");

        DB::statement("ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_shape_check CHECK (
            (mode = 'road' AND transfer_route_id IS NOT NULL AND pickup_time IS NOT NULL AND boat_sailing_id IS NULL)
            OR (mode = 'boat' AND transfer_route_id IS NULL AND pickup_time IS NULL AND flight_number IS NULL AND bags IS NULL AND transport_run_id IS NULL))");
    }
};
