<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 11. Legs get one charge type for both modes (`TransportChargeType`): scheduled and shared become per_person,
 * charter becomes private. The charter price moves onto the property's boat routes (`private_charge_item_id`, only
 * where empty), and a charter leg takes the one boat route that serves its direction; with several it stays empty and
 * staff pick it. Road routes become two-way (`direction` dropped). A departure's seats, fare or default vehicle that
 * equals its route's is cleared, so it reads the route's. Add-ons are not touched, so no booking's charge changes.
 * See docs/24-transportation/07-transportation.md#data-migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE unit_transport_legs DROP CONSTRAINT unit_transport_legs_charge_type_check');
        DB::statement('ALTER TABLE unit_transport_legs DROP CONSTRAINT unit_transport_legs_shape_check');
        DB::statement('ALTER TABLE unit_transport_legs DROP CONSTRAINT unit_boat_trips_departure_check');

        DB::statement("UPDATE unit_transport_legs SET charge_type = CASE charge_type
            WHEN 'scheduled' THEN 'per_person' WHEN 'shared' THEN 'per_person' WHEN 'charter' THEN 'private' ELSE charge_type END");

        $this->moveCharterPrice();

        DB::statement("ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_charge_type_check CHECK (
            (mode = 'boat' AND charge_type IN ('per_person', 'private', 'own'))
            OR (mode = 'road' AND charge_type IN ('per_person', 'private', 'included')))");
        DB::statement("ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_shape_check CHECK (
            (mode = 'road' AND transport_route_id IS NOT NULL AND pickup_time IS NOT NULL AND transport_departure_id IS NULL)
            OR (mode = 'boat' AND pickup_time IS NULL AND flight_number IS NULL AND bags IS NULL
                AND (charge_type = 'per_person') = (transport_departure_id IS NOT NULL)
                AND (charge_type = 'private' OR transport_route_id IS NULL)))");

        Schema::table('transport_routes', fn (Blueprint $table) => $table->dropColumn('direction'));

        $this->clearDepartureValuesEqualToRoute();
    }

    public function down(): void
    {
        DB::statement('UPDATE transport_departures d SET seats = COALESCE(d.seats, r.seats),
                charge_item_id = COALESCE(d.charge_item_id, r.per_person_charge_item_id),
                default_vehicle_id = COALESCE(d.default_vehicle_id, r.default_vehicle_id)
            FROM transport_routes r WHERE r.id = d.transport_route_id');

        Schema::table('transport_routes', fn (Blueprint $table) => $table->string('direction', 3)->nullable()->after('mode'));
        DB::statement("ALTER TABLE transport_routes ADD CONSTRAINT transport_routes_direction_check CHECK (direction IS NULL OR (mode = 'road' AND direction IN ('in', 'out')))");

        DB::statement('ALTER TABLE unit_transport_legs DROP CONSTRAINT unit_transport_legs_charge_type_check');
        DB::statement('ALTER TABLE unit_transport_legs DROP CONSTRAINT unit_transport_legs_shape_check');

        Schema::table('property_settings', function (Blueprint $table) {
            $table->foreignId('charter_charge_item_id')->nullable()->constrained('charge_items')->nullOnDelete();
        });

        DB::statement("UPDATE property_settings s SET charter_charge_item_id = r.item FROM (
                SELECT property_id, MIN(private_charge_item_id) AS item FROM transport_routes
                WHERE mode = 'boat' AND private_charge_item_id IS NOT NULL GROUP BY property_id) r
            WHERE r.property_id = s.property_id");
        DB::statement("UPDATE transport_routes SET private_charge_item_id = NULL WHERE mode = 'boat'");
        DB::statement("UPDATE unit_transport_legs SET transport_route_id = NULL WHERE mode = 'boat'");

        DB::statement("UPDATE unit_transport_legs SET charge_type = CASE
            WHEN mode = 'boat' AND charge_type = 'per_person' THEN 'scheduled'
            WHEN mode = 'boat' AND charge_type = 'private' THEN 'charter'
            WHEN mode = 'road' AND charge_type = 'per_person' THEN 'shared'
            ELSE charge_type END");

        DB::statement("ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_charge_type_check CHECK (
            (mode = 'boat' AND charge_type IN ('scheduled', 'charter', 'own'))
            OR (mode = 'road' AND charge_type IN ('shared', 'private', 'included')))");
        DB::statement("ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_shape_check CHECK (
            (mode = 'road' AND transport_route_id IS NOT NULL AND pickup_time IS NOT NULL)
            OR (mode = 'boat' AND transport_route_id IS NULL AND pickup_time IS NULL AND flight_number IS NULL AND bags IS NULL))");
        DB::statement("ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_boat_trips_departure_check CHECK ((charge_type = 'scheduled') = (transport_departure_id IS NOT NULL))");
    }

    /**
     * The property's charter item becomes the private price of each of its boat routes that has none. A charter leg
     * takes the boat route serving its direction: the one route with an active departure that way, else the property's
     * only boat route. Then the setting is dropped.
     */
    private function moveCharterPrice(): void
    {
        DB::statement("UPDATE transport_routes r SET private_charge_item_id = s.charter_charge_item_id
            FROM property_settings s
            WHERE s.property_id = r.property_id AND r.mode = 'boat' AND r.private_charge_item_id IS NULL
                AND s.charter_charge_item_id IS NOT NULL");

        DB::statement("UPDATE unit_transport_legs l SET transport_route_id = pick.route_id FROM (
                SELECT p.property_id, p.direction, MIN(p.route_id) AS route_id FROM (
                    SELECT DISTINCT d.property_id, d.direction, d.transport_route_id AS route_id
                    FROM transport_departures d JOIN transport_routes r ON r.id = d.transport_route_id
                    WHERE d.active AND r.active AND r.mode = 'boat') p
                GROUP BY p.property_id, p.direction HAVING COUNT(*) = 1) pick
            WHERE l.mode = 'boat' AND l.charge_type = 'private' AND l.transport_route_id IS NULL
                AND l.property_id = pick.property_id AND l.direction = pick.direction");

        DB::statement("UPDATE unit_transport_legs l SET transport_route_id = sole.route_id FROM (
                SELECT property_id, MIN(id) AS route_id FROM transport_routes WHERE mode = 'boat'
                GROUP BY property_id HAVING COUNT(*) = 1) sole
            WHERE l.mode = 'boat' AND l.charge_type = 'private' AND l.transport_route_id IS NULL
                AND l.property_id = sole.property_id");

        Schema::table('property_settings', fn (Blueprint $table) => $table->dropConstrainedForeignId('charter_charge_item_id'));
    }

    /** A departure value equal to its route's is cleared: `DepartureValues` reads the route's in its place. */
    private function clearDepartureValuesEqualToRoute(): void
    {
        foreach (['seats' => 'seats', 'charge_item_id' => 'per_person_charge_item_id', 'default_vehicle_id' => 'default_vehicle_id'] as $departureColumn => $routeColumn) {
            DB::statement("UPDATE transport_departures d SET {$departureColumn} = NULL FROM transport_routes r
                WHERE r.id = d.transport_route_id AND d.{$departureColumn} = r.{$routeColumn}");
        }
    }
};
