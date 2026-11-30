<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Routes, and boat departures grouped under them. One boat route per property per pick-up point, whatever the direction
 * (Sand Bay: Terminal Feri Menumbok for Boat in, Terminal Labuan for Boat out). A departure with no pick-up point goes on
 * a "Main jetty" route. `boat_departures` and `boat_departure_crew` are renamed, so every id and reference stays.
 * See docs/24-transportation/07-transportation.md#data-migration.
 */
return new class extends Migration
{
    private const ROUTE_KEY = "lower(COALESCE(NULLIF(TRIM(pickup_point), ''), 'Main jetty'))";

    public function up(): void
    {
        Schema::create('transport_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('mode', 10);
            $table->string('name', 60);
            $table->string('place', 120);
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        DB::statement("ALTER TABLE transport_routes ADD CONSTRAINT transport_routes_mode_check CHECK (mode IN ('boat', 'road'))");
        DB::statement('ALTER TABLE transport_routes ADD CONSTRAINT transport_routes_minutes_check CHECK (minutes IS NULL OR minutes > 0)');
        DB::statement('CREATE UNIQUE INDEX transport_routes_property_mode_name_unique ON transport_routes (property_id, mode, lower(name))');

        Schema::rename('boat_departures', 'transport_departures');
        Schema::rename('boat_departure_crew', 'transport_departure_crew');

        $departures = DB::table('transport_departures')->count();

        // One route per property and pick-up point, spelled as its first departure spells it.
        DB::statement('INSERT INTO transport_routes (property_id, mode, name, place, active, created_at, updated_at)
            SELECT DISTINCT ON (property_id, '.self::ROUTE_KEY.") property_id, 'boat',
                LEFT(COALESCE(NULLIF(TRIM(pickup_point), ''), 'Main jetty'), 60),
                LEFT(COALESCE(NULLIF(TRIM(pickup_point), ''), 'Main jetty'), 120),
                true, now(), now()
            FROM transport_departures ORDER BY property_id, ".self::ROUTE_KEY.', id');

        Schema::table('transport_departures', function (Blueprint $table) {
            $table->foreignId('transport_route_id')->nullable()->after('property_id')->constrained('transport_routes')->restrictOnDelete();
        });

        DB::statement('UPDATE transport_departures d SET transport_route_id = r.id FROM transport_routes r
            WHERE r.property_id = d.property_id AND lower(r.name) = LEFT('.str_replace('pickup_point', 'd.pickup_point', self::ROUTE_KEY).', 60)');

        throw_unless(
            DB::table('transport_departures')->whereNull('transport_route_id')->doesntExist()
                && DB::table('transport_departures')->count() === $departures,
            RuntimeException::class,
            'transport_departures: a departure has no route.',
        );

        DB::statement('ALTER TABLE transport_departures ALTER COLUMN transport_route_id SET NOT NULL');
        DB::statement('ALTER TABLE transport_departures DROP CONSTRAINT boat_departures_property_id_direction_leaves_at_unique');
        DB::statement('CREATE UNIQUE INDEX transport_departures_route_direction_leaves_at_unique ON transport_departures (transport_route_id, direction, leaves_at)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX transport_departures_route_direction_leaves_at_unique');
        DB::statement('ALTER TABLE transport_departures ADD CONSTRAINT boat_departures_property_id_direction_leaves_at_unique UNIQUE (property_id, direction, leaves_at)');

        Schema::table('transport_departures', fn (Blueprint $table) => $table->dropConstrainedForeignId('transport_route_id'));

        Schema::rename('transport_departure_crew', 'boat_departure_crew');
        Schema::rename('transport_departures', 'boat_departures');
        Schema::drop('transport_routes');
    }
};
