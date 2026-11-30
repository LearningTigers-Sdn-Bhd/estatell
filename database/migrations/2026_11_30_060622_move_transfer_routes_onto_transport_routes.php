<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Road routes move into `transport_routes` (step 9b). An In and an Out route with the same place, minutes and both prices
 * become one two-way route named after the In route; any other route keeps its direction until step 11. Road legs'
 * `transfer_route_id` becomes `transport_route_id`. Routes get their prices, seats and default vehicle; a boat route takes
 * a value its departures all share, and the departures keep theirs. See docs/24-transportation/07-transportation.md#data-migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transport_routes', function (Blueprint $table) {
            $table->string('direction', 3)->nullable()->after('mode');
            $table->unsignedInteger('seats')->nullable()->after('minutes');
            $table->foreignId('per_person_charge_item_id')->nullable()->after('seats')->constrained('charge_items')->restrictOnDelete();
            $table->foreignId('private_charge_item_id')->nullable()->after('per_person_charge_item_id')->constrained('charge_items')->restrictOnDelete();
            $table->foreignId('default_vehicle_id')->nullable()->after('private_charge_item_id')->constrained('transport_vehicles')->nullOnDelete();
        });

        DB::statement("ALTER TABLE transport_routes ADD CONSTRAINT transport_routes_direction_check CHECK (direction IS NULL OR (mode = 'road' AND direction IN ('in', 'out')))");
        DB::statement('ALTER TABLE transport_routes ADD CONSTRAINT transport_routes_seats_check CHECK (seats IS NULL OR seats > 0)');

        $this->copyRoadRoutes();
        $this->fillBoatRoutes();

        Schema::drop('transfer_routes');
    }

    public function down(): void
    {
        Schema::create('transfer_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->string('direction', 3);
            $table->string('name', 60);
            $table->string('place', 120);
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->foreignId('shared_charge_item_id')->nullable()->constrained('charge_items')->restrictOnDelete();
            $table->foreignId('private_charge_item_id')->nullable()->constrained('charge_items')->restrictOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX transfer_routes_property_name_unique ON transfer_routes (property_id, lower(name))');
        DB::statement('ALTER TABLE transfer_routes ADD CONSTRAINT transfer_routes_minutes_check CHECK (minutes IS NULL OR minutes > 0)');
        DB::statement("ALTER TABLE transfer_routes ADD CONSTRAINT transfer_routes_direction_check CHECK (direction IN ('in', 'out'))");

        // Each route keeps its id for its In (or only) direction. A two-way route's Out half gets a new id and " (out)",
        // so the names stay unique.
        $routes = DB::table('transport_routes')->where('mode', 'road')->orderBy('id')->get();
        $row = fn (stdClass $route, string $direction): array => [
            'property_id' => $route->property_id,
            'direction' => $direction,
            'name' => $route->direction === null && $direction === 'out' ? mb_substr($route->name, 0, 54).' (out)' : $route->name,
            'place' => $route->place,
            'minutes' => $route->minutes,
            'shared_charge_item_id' => $route->per_person_charge_item_id,
            'private_charge_item_id' => $route->private_charge_item_id,
            'active' => $route->active,
            'created_at' => $route->created_at,
            'updated_at' => $route->updated_at,
        ];

        $map = [];
        foreach ($routes as $route) {
            $direction = $route->direction ?? 'in';
            DB::table('transfer_routes')->insert(['id' => $route->id, ...$row($route, $direction)]);
            $map[$route->id.'|'.$direction] = $route->id;
        }

        DB::statement("SELECT setval(pg_get_serial_sequence('transfer_routes', 'id'), GREATEST((SELECT COALESCE(MAX(id), 0) FROM transport_routes), 1))");

        foreach ($routes->whereNull('direction') as $route) {
            $map[$route->id.'|out'] = DB::table('transfer_routes')->insertGetId($row($route, 'out'));
        }

        DB::statement('ALTER TABLE unit_transport_legs DROP CONSTRAINT unit_transport_legs_transport_route_id_foreign');
        $this->remapLegs($map, 'l.transport_route_id', "l.transport_route_id || '|' || l.direction");
        Schema::table('unit_transport_legs', function (Blueprint $table) {
            $table->renameColumn('transport_route_id', 'transfer_route_id');
            $table->foreign('transfer_route_id')->references('id')->on('transfer_routes')->restrictOnDelete();
        });

        DB::table('transport_routes')->where('mode', 'road')->delete();

        DB::statement('ALTER TABLE transport_routes DROP CONSTRAINT transport_routes_direction_check');
        DB::statement('ALTER TABLE transport_routes DROP CONSTRAINT transport_routes_seats_check');
        Schema::table('transport_routes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_vehicle_id');
            $table->dropConstrainedForeignId('private_charge_item_id');
            $table->dropConstrainedForeignId('per_person_charge_item_id');
            $table->dropColumn(['direction', 'seats']);
        });
    }

    /**
     * Each transfer route becomes a road route; a matching Out route joins the first unpaired matching In route.
     */
    private function copyRoadRoutes(): void
    {
        $routes = DB::table('transfer_routes')->orderBy('id')->get();
        $legs = DB::table('unit_transport_legs')->where('mode', 'road')->count();
        $key = fn (stdClass $route): string => implode('|', [
            $route->property_id, mb_strtolower(trim($route->place)), $route->minutes, $route->shared_charge_item_id, $route->private_charge_item_id,
        ]);

        /** @var array<string, list<stdClass>> $unpairedIns */
        $unpairedIns = [];
        $outFor = [];
        foreach ($routes->where('direction', 'in') as $in) {
            $unpairedIns[$key($in)][] = $in;
        }
        foreach ($routes->where('direction', 'out') as $out) {
            $in = isset($unpairedIns[$key($out)]) ? array_shift($unpairedIns[$key($out)]) : null;
            if ($in !== null) {
                $outFor[$in->id] = $out;
            }
        }
        $merged = array_map(fn (stdClass $out): int => $out->id, $outFor);

        $map = [];
        foreach ($routes as $route) {
            if (in_array($route->id, $merged, true)) {
                continue;
            }

            $out = $outFor[$route->id] ?? null;
            $map[$route->id] = DB::table('transport_routes')->insertGetId([
                'property_id' => $route->property_id,
                'mode' => 'road',
                'direction' => $out === null ? $route->direction : null,
                'name' => $route->name,
                'place' => $route->place,
                'minutes' => $route->minutes,
                'per_person_charge_item_id' => $route->shared_charge_item_id,
                'private_charge_item_id' => $route->private_charge_item_id,
                'active' => $route->active || ($out !== null && $out->active),
                'created_at' => $route->created_at,
                'updated_at' => $route->updated_at,
            ]);

            if ($out !== null) {
                $map[$out->id] = $map[$route->id];
            }
        }

        DB::statement('ALTER TABLE unit_transport_legs DROP CONSTRAINT unit_transport_legs_transfer_route_id_foreign');
        $this->remapLegs($map, 'l.transfer_route_id', 'l.transfer_route_id::text');
        Schema::table('unit_transport_legs', function (Blueprint $table) {
            $table->renameColumn('transfer_route_id', 'transport_route_id');
            $table->foreign('transport_route_id')->references('id')->on('transport_routes')->restrictOnDelete();
        });

        $roadRoutes = DB::table('transport_routes')->where('mode', 'road')->count();
        $legsOnRoadRoutes = DB::table('unit_transport_legs as l')
            ->join('transport_routes as r', 'r.id', '=', 'l.transport_route_id')
            ->where('l.mode', 'road')->where('r.mode', 'road')
            ->where(fn ($query) => $query->whereNull('r.direction')->orWhereColumn('r.direction', 'l.direction'))
            ->count();

        throw_unless(
            $roadRoutes === $routes->count() - count($merged) && $legsOnRoadRoutes === $legs,
            RuntimeException::class,
            'transport_routes: the road routes or their legs do not match the transfer routes.',
        );
    }

    /**
     * A boat route takes the seats, fare and default boat that all its departures share. The departures keep theirs
     * until step 11.
     */
    private function fillBoatRoutes(): void
    {
        foreach (['seats' => 'seats', 'per_person_charge_item_id' => 'charge_item_id', 'default_vehicle_id' => 'default_vehicle_id'] as $routeColumn => $departureColumn) {
            DB::statement("UPDATE transport_routes r SET {$routeColumn} = d.value FROM (
                    SELECT transport_route_id, MIN({$departureColumn}) AS value FROM transport_departures GROUP BY transport_route_id
                    HAVING COUNT(DISTINCT {$departureColumn}) = 1 AND COUNT({$departureColumn}) = COUNT(*)
                ) d WHERE d.transport_route_id = r.id AND r.mode = 'boat'");
        }
    }

    /**
     * Point every road leg at its new route in one statement, so a new id never meets an old one mid-way.
     *
     * @param  array<int|string, int>  $map  Old key => new route id.
     */
    private function remapLegs(array $map, string $column, string $keyExpression): void
    {
        if ($map === []) {
            return;
        }

        $values = implode(', ', array_map(fn (int|string $old, int $new): string => '('.DB::getPdo()->quote((string) $old).', '.$new.')', array_keys($map), $map));
        $target = str_replace('l.', '', $column);

        DB::statement("UPDATE unit_transport_legs l SET {$target} = m.new_id FROM (VALUES {$values}) AS m(old_key, new_id)
            WHERE l.mode = 'road' AND {$keyExpression} = m.old_key");
    }
};
