<?php

use App\Enums\TransportMode;
use App\Models\ChargeItem;
use App\Models\TransportDeparture;
use App\Models\TransportRoute;
use App\Models\TransportVehicle;
use App\Models\UnitTransportLeg;
use App\Services\Transportation\DepartureValues;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../Support/TransferHelpers.php';
require_once __DIR__.'/../Support/TransportMigrationHelpers.php';

const TRANSFER_ROUTES_MIGRATION = '2026_11_30_060622_move_transfer_routes_onto_transport_routes';

test('an In and an Out route with the same place, minutes and prices become one two-way route named after the In route', function () {
    $fixture = transferFixture();
    $property = $fixture['property'];
    $in = UnitTransportLeg::factory()->road()->create(['property_id' => $property->id, 'reservation_unit_id' => $fixture['unit']->id, 'transport_route_id' => $fixture['in']->id]);
    $out = UnitTransportLeg::factory()->road()->create(['property_id' => $property->id, 'reservation_unit_id' => $fixture['unit']->id, 'direction' => 'out', 'transport_route_id' => $fixture['out']->id]);

    atTransportMigration(TRANSFER_ROUTES_MIGRATION, function ($migration) use ($fixture, $property) {
        $migration->down();
        expect(Schema::hasTable('transfer_routes'))->toBeTrue();

        $row = ['property_id' => $property->id, 'minutes' => 40, 'shared_charge_item_id' => $fixture['shared']->id, 'private_charge_item_id' => null, 'active' => true];
        $fixtureRoutes = DB::table('transfer_routes')->pluck('id')->all();
        $airportIn = DB::table('transfer_routes')->insertGetId([...$row, 'direction' => 'in', 'name' => 'Sandakan Airport to Resort', 'place' => 'Sandakan Airport']);
        $airportOut = DB::table('transfer_routes')->insertGetId([...$row, 'direction' => 'out', 'name' => 'Resort to Sandakan Airport', 'place' => ' sandakan airport ', 'active' => false]);
        $city = DB::table('transfer_routes')->insertGetId([...$row, 'direction' => 'in', 'name' => 'KK City to Resort', 'place' => 'KK City', 'private_charge_item_id' => $fixture['private']->id]);
        // The same place but another price: no merge.
        $cityOut = DB::table('transfer_routes')->insertGetId([...$row, 'direction' => 'out', 'name' => 'Resort to KK City', 'place' => 'KK City']);
        DB::table('unit_transport_legs')->where('mode', 'road')->where('direction', 'in')->update(['transfer_route_id' => $airportIn]);
        DB::table('unit_transport_legs')->where('mode', 'road')->where('direction', 'out')->update(['transfer_route_id' => $airportOut]);
        DB::table('transfer_routes')->whereIn('id', $fixtureRoutes)->delete();

        $migration->up();

        $routes = DB::table('transport_routes')->where('mode', 'road')->where('property_id', $property->id)->orderBy('name')->get()->keyBy('name');

        expect(Schema::hasTable('transfer_routes'))->toBeFalse()
            ->and($routes->keys()->all())->toBe(['KK City to Resort', 'Resort to KK City', 'Sandakan Airport to Resort'])
            ->and($routes['Sandakan Airport to Resort']->direction)->toBeNull()
            ->and($routes['Sandakan Airport to Resort']->active)->toBeTrue()
            ->and($routes['Sandakan Airport to Resort']->per_person_charge_item_id)->toBe($fixture['shared']->id)
            ->and($routes['KK City to Resort']->direction)->toBe('in')
            ->and($routes['KK City to Resort']->private_charge_item_id)->toBe($fixture['private']->id)
            ->and($routes['Resort to KK City']->direction)->toBe('out')
            ->and(DB::table('unit_transport_legs')->where('mode', 'road')->distinct()->pluck('transport_route_id')->all())->toBe([$routes['Sandakan Airport to Resort']->id]);
    });

    expect(UnitTransportLeg::query()->ofMode(TransportMode::Road)->count())->toBe(2)
        ->and(movedTransfer($in)->transportRoute->name)->toBe('Sandakan Airport to Resort')
        ->and(movedTransfer($out)->transportRoute->name)->toBe('Sandakan Airport to Resort');
});

test('a boat route takes the seats, fare and boat its departures all share, and step 11 clears the departure values equal to the route\'s', function () {
    $fixture = transferFixture();
    $property = $fixture['property'];
    $fare = ChargeItem::factory()->for($property)->create();
    $boat = TransportVehicle::factory()->boat()->for($property)->create();
    $route = TransportRoute::factory()->for($property)->create();
    $mixed = TransportRoute::factory()->for($property)->create();
    TransportDeparture::factory()->for($property)->create(['transport_route_id' => $route->id, 'seats' => 8, 'charge_item_id' => $fare->id, 'default_vehicle_id' => $boat->id, 'leaves_at' => '07:00', 'arrives_at' => '08:00']);
    $second = TransportDeparture::factory()->for($property)->out()->create(['transport_route_id' => $route->id, 'seats' => 8, 'charge_item_id' => $fare->id, 'default_vehicle_id' => null, 'leaves_at' => '15:00', 'arrives_at' => '16:00']);
    TransportDeparture::factory()->for($property)->create(['transport_route_id' => $mixed->id, 'seats' => 8]);
    TransportDeparture::factory()->for($property)->out()->create(['transport_route_id' => $mixed->id, 'seats' => 12]);

    atTransportMigration(TRANSFER_ROUTES_MIGRATION, function ($migration) {
        $migration->down();
        $migration->up();
    });

    $route->refresh();

    expect($route->seats)->toBe(8)
        ->and($route->per_person_charge_item_id)->toBe($fare->id)
        ->and($route->default_vehicle_id)->toBeNull()
        ->and($mixed->refresh()->seats)->toBeNull()
        ->and($second->refresh()->seats)->toBeNull()
        ->and($second->charge_item_id)->toBeNull()
        ->and(app(DepartureValues::class)->seats($second))->toBe(8)
        ->and(app(DepartureValues::class)->chargeItemId($second))->toBe($fare->id);
});
