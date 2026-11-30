<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Land transfers become road legs. Each `unit_transfers` row is copied into `unit_transport_legs` (mode `road`, its
 * mode as the charge type) with a new id, its charge add-ons follow into `unit_transport_leg_add_ons`, and the counts
 * are checked before the old tables are dropped. The add-on link column becomes `unit_transport_leg_id`. Road routes
 * stay in `transfer_routes` until Settings › Transportation. See docs/24-transportation/07-transportation.md#data-migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        $transfers = DB::table('unit_transfers')->count();
        $transferAddOns = DB::table('unit_transfer_add_ons')->count();
        $legAddOns = DB::table('unit_transport_leg_add_ons')->count();

        Schema::table('unit_transport_legs', function (Blueprint $table) {
            $table->foreignId('transfer_route_id')->nullable()->after('boat_sailing_id')->constrained('transfer_routes')->restrictOnDelete();
            $table->time('pickup_time')->nullable()->after('transfer_route_id');
            $table->string('flight_number', 10)->nullable()->after('pickup_time');
            $table->unsignedSmallInteger('bags')->nullable()->after('flight_number');
            $table->foreignId('transport_run_id')->nullable()->after('bags')->constrained('transport_runs')->nullOnDelete();
            $table->unsignedBigInteger('legacy_transfer_id')->nullable();
        });

        DB::statement('ALTER TABLE unit_transport_legs DROP CONSTRAINT unit_transport_legs_charge_type_check');
        DB::statement("ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_charge_type_check CHECK (
            (mode = 'boat' AND charge_type IN ('scheduled', 'charter', 'own'))
            OR (mode = 'road' AND charge_type IN ('shared', 'private', 'included')))");

        DB::statement("INSERT INTO unit_transport_legs (property_id, reservation_unit_id, mode, direction, charge_type, transfer_route_id,
                pickup_time, flight_number, bags, note, transport_run_id, legacy_transfer_id, created_at, updated_at)
            SELECT property_id, reservation_unit_id, 'road', direction, mode, transfer_route_id,
                pickup_time, flight_number, bags, note, transport_run_id, id, created_at, updated_at
            FROM unit_transfers");

        Schema::table('unit_transport_leg_add_ons', function (Blueprint $table) {
            $table->renameColumn('unit_boat_trip_id', 'unit_transport_leg_id');
        });

        DB::statement('INSERT INTO unit_transport_leg_add_ons (unit_transport_leg_id, unit_add_on_id, created_at, updated_at)
            SELECT l.id, a.unit_add_on_id, a.created_at, a.updated_at
            FROM unit_transfer_add_ons a JOIN unit_transport_legs l ON l.legacy_transfer_id = a.unit_transfer_id');

        throw_unless(
            DB::table('unit_transport_legs')->where('mode', 'road')->count() === $transfers
                && DB::table('unit_transport_leg_add_ons')->count() === $legAddOns + $transferAddOns,
            RuntimeException::class,
            'unit_transport_legs: the copied transfers or their add-ons do not match the old rows.',
        );

        Schema::table('unit_transport_legs', fn (Blueprint $table) => $table->dropColumn('legacy_transfer_id'));
        Schema::drop('unit_transfer_add_ons');
        Schema::drop('unit_transfers');

        DB::statement("ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_shape_check CHECK (
            (mode = 'road' AND transfer_route_id IS NOT NULL AND pickup_time IS NOT NULL AND boat_sailing_id IS NULL)
            OR (mode = 'boat' AND transfer_route_id IS NULL AND pickup_time IS NULL AND flight_number IS NULL AND bags IS NULL AND transport_run_id IS NULL))");
        DB::statement('ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_bags_check CHECK (bags IS NULL OR bags BETWEEN 0 AND 99)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE unit_transport_legs DROP CONSTRAINT unit_transport_legs_bags_check');
        DB::statement('ALTER TABLE unit_transport_legs DROP CONSTRAINT unit_transport_legs_shape_check');

        Schema::create('unit_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reservation_unit_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 10);
            $table->string('mode', 10);
            $table->foreignId('transfer_route_id')->constrained()->restrictOnDelete();
            $table->time('pickup_time');
            $table->string('flight_number', 10)->nullable();
            $table->unsignedSmallInteger('bags')->nullable();
            $table->foreignId('transport_run_id')->nullable()->constrained('transport_runs')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->timestamps();
            $table->unique(['reservation_unit_id', 'direction']);
        });

        DB::statement("ALTER TABLE unit_transfers ADD CONSTRAINT unit_transfers_direction_check CHECK (direction IN ('in', 'out'))");
        DB::statement("ALTER TABLE unit_transfers ADD CONSTRAINT unit_transfers_mode_check CHECK (mode IN ('shared', 'private', 'included'))");
        DB::statement('ALTER TABLE unit_transfers ADD CONSTRAINT unit_transfers_bags_check CHECK (bags IS NULL OR bags BETWEEN 0 AND 99)');

        Schema::create('unit_transfer_add_ons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_add_on_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        // The road legs keep their ids as transfer ids.
        DB::statement("INSERT INTO unit_transfers (id, property_id, reservation_unit_id, direction, mode, transfer_route_id, pickup_time,
                flight_number, bags, transport_run_id, note, created_at, updated_at)
            SELECT id, property_id, reservation_unit_id, direction, charge_type, transfer_route_id, pickup_time,
                flight_number, bags, transport_run_id, note, created_at, updated_at
            FROM unit_transport_legs WHERE mode = 'road'");
        DB::statement("SELECT setval(pg_get_serial_sequence('unit_transfers', 'id'), GREATEST((SELECT COALESCE(MAX(id), 0) FROM unit_transfers), 1))");

        DB::statement("INSERT INTO unit_transfer_add_ons (unit_transfer_id, unit_add_on_id, created_at, updated_at)
            SELECT a.unit_transport_leg_id, a.unit_add_on_id, a.created_at, a.updated_at
            FROM unit_transport_leg_add_ons a JOIN unit_transport_legs l ON l.id = a.unit_transport_leg_id WHERE l.mode = 'road'");

        DB::table('unit_transport_legs')->where('mode', 'road')->delete();

        Schema::table('unit_transport_leg_add_ons', function (Blueprint $table) {
            $table->renameColumn('unit_transport_leg_id', 'unit_boat_trip_id');
        });

        DB::statement('ALTER TABLE unit_transport_legs DROP CONSTRAINT unit_transport_legs_charge_type_check');
        DB::statement("ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_charge_type_check CHECK (charge_type IN ('scheduled', 'charter', 'own'))");

        Schema::table('unit_transport_legs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('transport_run_id');
            $table->dropColumn(['bags', 'flight_number', 'pickup_time']);
            $table->dropConstrainedForeignId('transfer_route_id');
        });
    }
};
