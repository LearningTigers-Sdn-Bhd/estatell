<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One vehicles table for boats and vans. Boats keep their ids; vans get new ids and every reference follows.
 * See docs/24-transportation/07-transportation.md#data-migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transport_vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('mode', 10);
            $table->string('name', 60);
            $table->string('registration', 30)->nullable();
            $table->unsignedSmallInteger('seats')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unsignedBigInteger('legacy_transfer_vehicle_id')->nullable();
        });

        DB::statement("ALTER TABLE transport_vehicles ADD CONSTRAINT transport_vehicles_mode_check CHECK (mode IN ('boat', 'road'))");
        DB::statement('ALTER TABLE transport_vehicles ADD CONSTRAINT transport_vehicles_seats_check CHECK (seats IS NULL OR seats > 0)');
        DB::statement('CREATE UNIQUE INDEX transport_vehicles_property_mode_name_unique ON transport_vehicles (property_id, mode, lower(name))');

        $boats = DB::table('boats')->count();
        $vans = DB::table('transfer_vehicles')->count();

        DB::statement("INSERT INTO transport_vehicles (id, property_id, mode, name, registration, seats, active, created_at, updated_at)
            SELECT id, property_id, 'boat', name, registration, seats, active, created_at, updated_at FROM boats");
        DB::statement("SELECT setval(pg_get_serial_sequence('transport_vehicles', 'id'), GREATEST((SELECT COALESCE(MAX(id), 0) FROM transport_vehicles), 1))");
        DB::statement("INSERT INTO transport_vehicles (property_id, mode, name, registration, seats, active, created_at, updated_at, legacy_transfer_vehicle_id)
            SELECT property_id, 'road', name, plate, seats, active, created_at, updated_at, id FROM transfer_vehicles ORDER BY id");

        throw_unless(
            DB::table('transport_vehicles')->where('mode', 'boat')->count() === $boats
                && DB::table('transport_vehicles')->where('mode', 'road')->count() === $vans,
            RuntimeException::class,
            'transport_vehicles: the copied counts do not match boats and transfer_vehicles.',
        );

        Schema::table('boat_departures', fn (Blueprint $table) => $table->dropForeign(['default_boat_id']));
        Schema::table('boat_sailings', fn (Blueprint $table) => $table->dropForeign(['boat_id']));
        Schema::table('unit_transfers', fn (Blueprint $table) => $table->dropForeign(['transfer_vehicle_id']));

        DB::statement('UPDATE unit_transfers SET transfer_vehicle_id = v.id FROM transport_vehicles v
            WHERE v.legacy_transfer_vehicle_id = unit_transfers.transfer_vehicle_id');

        Schema::table('boat_departures', fn (Blueprint $table) => $table->foreign('default_boat_id')->references('id')->on('transport_vehicles')->nullOnDelete());
        Schema::table('boat_sailings', fn (Blueprint $table) => $table->foreign('boat_id')->references('id')->on('transport_vehicles')->restrictOnDelete());
        Schema::table('unit_transfers', fn (Blueprint $table) => $table->foreign('transfer_vehicle_id')->references('id')->on('transport_vehicles')->restrictOnDelete());

        Schema::table('transport_vehicles', fn (Blueprint $table) => $table->dropColumn('legacy_transfer_vehicle_id'));

        Schema::drop('boats');
        Schema::drop('transfer_vehicles');
    }

    public function down(): void
    {
        Schema::create('boats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('registration', 30)->nullable();
            $table->unsignedInteger('seats')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX boats_property_name_unique ON boats (property_id, lower(name))');
        DB::statement('ALTER TABLE boats ADD CONSTRAINT boats_seats_check CHECK (seats IS NULL OR seats > 0)');

        Schema::create('transfer_vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('plate', 20)->nullable();
            $table->unsignedSmallInteger('seats')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX transfer_vehicles_property_name_unique ON transfer_vehicles (property_id, lower(name))');
        DB::statement('ALTER TABLE transfer_vehicles ADD CONSTRAINT transfer_vehicles_seats_check CHECK (seats IS NULL OR seats > 0)');

        Schema::table('boat_departures', fn (Blueprint $table) => $table->dropForeign(['default_boat_id']));
        Schema::table('boat_sailings', fn (Blueprint $table) => $table->dropForeign(['boat_id']));
        Schema::table('unit_transfers', fn (Blueprint $table) => $table->dropForeign(['transfer_vehicle_id']));

        DB::statement("INSERT INTO boats (id, property_id, name, registration, seats, active, created_at, updated_at)
            SELECT id, property_id, name, registration, seats, active, created_at, updated_at FROM transport_vehicles WHERE mode = 'boat'");
        DB::statement("INSERT INTO transfer_vehicles (id, property_id, name, plate, seats, active, created_at, updated_at)
            SELECT id, property_id, name, LEFT(registration, 20), seats, active, created_at, updated_at FROM transport_vehicles WHERE mode = 'road'");
        DB::statement("SELECT setval(pg_get_serial_sequence('boats', 'id'), GREATEST((SELECT COALESCE(MAX(id), 0) FROM boats), 1))");
        DB::statement("SELECT setval(pg_get_serial_sequence('transfer_vehicles', 'id'), GREATEST((SELECT COALESCE(MAX(id), 0) FROM transfer_vehicles), 1))");

        Schema::table('boat_departures', fn (Blueprint $table) => $table->foreign('default_boat_id')->references('id')->on('boats')->nullOnDelete());
        Schema::table('boat_sailings', fn (Blueprint $table) => $table->foreign('boat_id')->references('id')->on('boats')->restrictOnDelete());
        Schema::table('unit_transfers', fn (Blueprint $table) => $table->foreign('transfer_vehicle_id')->references('id')->on('transfer_vehicles')->restrictOnDelete());

        Schema::drop('transport_vehicles');
    }
};
