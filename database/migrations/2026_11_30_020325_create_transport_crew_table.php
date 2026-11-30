<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One crew list for boat crew and drivers. Boat crew keep their ids. A driver with the same name as a crew member of the
 * same property becomes that person; other drivers get new ids. The driver's subcontractor becomes `works_for`.
 * See docs/24-transportation/07-transportation.md#data-migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transport_crew', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('phone', 30)->nullable();
            $table->string('works_for', 60)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX transport_crew_property_name_unique ON transport_crew (property_id, lower(name))');

        $crew = DB::table('boat_crew_members')->count();
        $drivers = DB::table('transfer_drivers')->count();

        DB::statement('INSERT INTO transport_crew (id, property_id, name, phone, active, created_at, updated_at)
            SELECT id, property_id, name, phone, active, created_at, updated_at FROM boat_crew_members');
        DB::statement("SELECT setval(pg_get_serial_sequence('transport_crew', 'id'), GREATEST((SELECT COALESCE(MAX(id), 0) FROM transport_crew), 1))");

        DB::statement('CREATE TEMPORARY TABLE transport_crew_driver_map (driver_id bigint PRIMARY KEY, crew_id bigint NOT NULL)');

        // Drivers who are already on the boat crew list, by name, become that person.
        DB::statement('INSERT INTO transport_crew_driver_map (driver_id, crew_id)
            SELECT d.id, c.id FROM transfer_drivers d
            JOIN transport_crew c ON c.property_id = d.property_id AND lower(c.name) = lower(d.name)');
        $merged = DB::table('transport_crew_driver_map')->count();
        DB::statement('UPDATE transport_crew c SET works_for = d.subcontractor, phone = COALESCE(c.phone, d.phone), active = c.active OR d.active
            FROM transport_crew_driver_map m JOIN transfer_drivers d ON d.id = m.driver_id
            WHERE c.id = m.crew_id');

        // The other drivers are added, in id order, and mapped to their new ids by property and name.
        DB::statement('INSERT INTO transport_crew (property_id, name, phone, works_for, active, created_at, updated_at)
            SELECT property_id, name, phone, subcontractor, active, created_at, updated_at FROM transfer_drivers
            WHERE id NOT IN (SELECT driver_id FROM transport_crew_driver_map) ORDER BY id');
        DB::statement('INSERT INTO transport_crew_driver_map (driver_id, crew_id)
            SELECT d.id, c.id FROM transfer_drivers d
            JOIN transport_crew c ON c.property_id = d.property_id AND lower(c.name) = lower(d.name)
            WHERE d.id NOT IN (SELECT driver_id FROM transport_crew_driver_map)');

        throw_unless(
            DB::table('transport_crew')->count() === $crew + $drivers - $merged
                && DB::table('transport_crew_driver_map')->count() === $drivers,
            RuntimeException::class,
            'transport_crew: the copied counts do not match boat_crew_members and transfer_drivers.',
        );

        Schema::table('boat_departure_crew', fn (Blueprint $table) => $table->dropForeign(['boat_crew_member_id']));
        Schema::table('boat_sailing_crew', fn (Blueprint $table) => $table->dropForeign(['boat_crew_member_id']));
        Schema::table('unit_transfers', fn (Blueprint $table) => $table->dropForeign(['transfer_driver_id']));

        DB::statement('UPDATE unit_transfers SET transfer_driver_id = m.crew_id FROM transport_crew_driver_map m
            WHERE m.driver_id = unit_transfers.transfer_driver_id');

        Schema::table('boat_departure_crew', fn (Blueprint $table) => $table->foreign('boat_crew_member_id')->references('id')->on('transport_crew')->restrictOnDelete());
        Schema::table('boat_sailing_crew', fn (Blueprint $table) => $table->foreign('boat_crew_member_id')->references('id')->on('transport_crew')->restrictOnDelete());
        Schema::table('unit_transfers', fn (Blueprint $table) => $table->foreign('transfer_driver_id')->references('id')->on('transport_crew')->restrictOnDelete());

        DB::statement('DROP TABLE transport_crew_driver_map');
        Schema::drop('boat_crew_members');
        Schema::drop('transfer_drivers');
    }

    /**
     * Both old lists come back holding every crew member, with the same ids, so every reference still points at a row.
     */
    public function down(): void
    {
        Schema::create('boat_crew_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('phone', 30)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX boat_crew_members_property_name_unique ON boat_crew_members (property_id, lower(name))');

        Schema::create('transfer_drivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('phone', 30)->nullable();
            $table->string('subcontractor', 60)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX transfer_drivers_property_name_unique ON transfer_drivers (property_id, lower(name))');

        Schema::table('boat_departure_crew', fn (Blueprint $table) => $table->dropForeign(['boat_crew_member_id']));
        Schema::table('boat_sailing_crew', fn (Blueprint $table) => $table->dropForeign(['boat_crew_member_id']));
        Schema::table('unit_transfers', fn (Blueprint $table) => $table->dropForeign(['transfer_driver_id']));

        DB::statement('INSERT INTO boat_crew_members (id, property_id, name, phone, active, created_at, updated_at)
            SELECT id, property_id, name, phone, active, created_at, updated_at FROM transport_crew');
        DB::statement('INSERT INTO transfer_drivers (id, property_id, name, phone, subcontractor, active, created_at, updated_at)
            SELECT id, property_id, name, phone, works_for, active, created_at, updated_at FROM transport_crew');
        DB::statement("SELECT setval(pg_get_serial_sequence('boat_crew_members', 'id'), GREATEST((SELECT COALESCE(MAX(id), 0) FROM boat_crew_members), 1))");
        DB::statement("SELECT setval(pg_get_serial_sequence('transfer_drivers', 'id'), GREATEST((SELECT COALESCE(MAX(id), 0) FROM transfer_drivers), 1))");

        Schema::table('boat_departure_crew', fn (Blueprint $table) => $table->foreign('boat_crew_member_id')->references('id')->on('boat_crew_members')->restrictOnDelete());
        Schema::table('boat_sailing_crew', fn (Blueprint $table) => $table->foreign('boat_crew_member_id')->references('id')->on('boat_crew_members')->restrictOnDelete());
        Schema::table('unit_transfers', fn (Blueprint $table) => $table->foreign('transfer_driver_id')->references('id')->on('transfer_drivers')->restrictOnDelete());

        Schema::drop('transport_crew');
    }
};
