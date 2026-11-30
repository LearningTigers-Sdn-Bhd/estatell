<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Van runs are stored. A transfer with a vehicle or a driver points at a road run: one per date, direction, pick-up
 * time, vehicle and driver (the one in charge). The vehicle and driver columns on `unit_transfers` go.
 * See docs/24-transportation/07-transportation.md#data-migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unit_transfers', function (Blueprint $table) {
            $table->foreignId('transport_run_id')->nullable()->after('bags')->constrained('transport_runs')->nullOnDelete();
        });
        Schema::table('transport_runs', function (Blueprint $table) {
            $table->unsignedBigInteger('legacy_driver_id')->nullable();
        });

        $assigned = DB::table('unit_transfers')->where(fn ($query) => $query->whereNotNull('transfer_vehicle_id')->orWhereNotNull('transfer_driver_id'))->count();

        // One road run per group of transfers that share the date, direction, pick-up time, vehicle and driver.
        DB::statement("INSERT INTO transport_runs (property_id, mode, date, kind, direction, leaves_at, boat_id, legacy_driver_id, created_at, updated_at)
            SELECT t.property_id, 'road', CASE WHEN t.direction = 'in' THEN u.arrival_date ELSE u.departure_date END, 'guests',
                t.direction, t.pickup_time, t.transfer_vehicle_id, t.transfer_driver_id, now(), now()
            FROM unit_transfers t JOIN reservation_units u ON u.id = t.reservation_unit_id
            WHERE t.transfer_vehicle_id IS NOT NULL OR t.transfer_driver_id IS NOT NULL
            GROUP BY t.property_id, CASE WHEN t.direction = 'in' THEN u.arrival_date ELSE u.departure_date END, t.direction,
                t.pickup_time, t.transfer_vehicle_id, t.transfer_driver_id");

        DB::statement("UPDATE unit_transfers t SET transport_run_id = r.id
            FROM reservation_units u, transport_runs r
            WHERE u.id = t.reservation_unit_id AND r.mode = 'road' AND r.property_id = t.property_id
                AND r.date = CASE WHEN t.direction = 'in' THEN u.arrival_date ELSE u.departure_date END
                AND r.direction = t.direction AND r.leaves_at = t.pickup_time
                AND r.boat_id IS NOT DISTINCT FROM t.transfer_vehicle_id AND r.legacy_driver_id IS NOT DISTINCT FROM t.transfer_driver_id");

        DB::statement("INSERT INTO transport_run_crew (boat_sailing_id, boat_crew_member_id, in_charge, created_at, updated_at)
            SELECT id, legacy_driver_id, true, now(), now() FROM transport_runs WHERE mode = 'road' AND legacy_driver_id IS NOT NULL");

        throw_unless(
            DB::table('unit_transfers')->whereNotNull('transport_run_id')->count() === $assigned,
            RuntimeException::class,
            'unit_transfers: a transfer with a vehicle or driver has no run.',
        );

        Schema::table('transport_runs', fn (Blueprint $table) => $table->dropColumn('legacy_driver_id'));
        Schema::table('unit_transfers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('transfer_vehicle_id');
            $table->dropConstrainedForeignId('transfer_driver_id');
        });

        DB::statement("ALTER TABLE transport_runs ADD CONSTRAINT transport_runs_road_check CHECK (mode = 'boat' OR (kind = 'guests' AND boat_departure_id IS NULL AND leaves_at IS NOT NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE transport_runs DROP CONSTRAINT transport_runs_road_check');

        Schema::table('unit_transfers', function (Blueprint $table) {
            $table->foreignId('transfer_vehicle_id')->nullable()->constrained('transport_vehicles')->restrictOnDelete();
            $table->foreignId('transfer_driver_id')->nullable()->constrained('transport_crew')->restrictOnDelete();
        });

        DB::statement('UPDATE unit_transfers t SET transfer_vehicle_id = r.boat_id,
                transfer_driver_id = (SELECT c.boat_crew_member_id FROM transport_run_crew c WHERE c.boat_sailing_id = r.id AND c.in_charge LIMIT 1)
            FROM transport_runs r WHERE r.id = t.transport_run_id');

        Schema::table('unit_transfers', fn (Blueprint $table) => $table->dropConstrainedForeignId('transport_run_id'));
        DB::table('transport_runs')->where('mode', 'road')->delete();
    }
};
