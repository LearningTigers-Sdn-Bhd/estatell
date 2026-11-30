<?php

use App\Enums\ChargingUnit;
use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Models\ChargeItem;
use App\Models\TransportDeparture;
use App\Models\TransportRoute;
use App\Models\UnitTransportLeg;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../Support/BoatSailingHelpers.php';
require_once __DIR__.'/../Support/TransferHelpers.php';
require_once __DIR__.'/../Support/TransportMigrationHelpers.php';

const CHARGE_TYPE_MIGRATION = '2026_11_30_104717_make_transport_legs_one_charge_type';

test('the migration gives both modes one charge type, keeping every leg', function () {
    $setup = sailingSetup();
    $transfer = transferFixture();
    $scheduled = UnitTransportLeg::factory()->create(['property_id' => $setup['property']->id, 'reservation_unit_id' => sailingUnit($setup['property'])->id, 'transport_departure_id' => $setup['departure']->id]);
    $own = UnitTransportLeg::factory()->own()->create(['property_id' => $setup['property']->id, 'reservation_unit_id' => sailingUnit($setup['property'])->id]);
    $shared = UnitTransportLeg::factory()->road()->create(['property_id' => $transfer['property']->id, 'reservation_unit_id' => $transfer['unit']->id, 'transport_route_id' => $transfer['in']->id]);
    $included = UnitTransportLeg::factory()->road()->out()->create(['property_id' => $transfer['property']->id, 'reservation_unit_id' => $transfer['unit']->id, 'transport_route_id' => $transfer['out']->id, 'charge_type' => TransportChargeType::Included]);

    atTransportMigration(CHARGE_TYPE_MIGRATION, function ($migration) use ($scheduled, $own, $shared, $included) {
        $migration->down();

        expect(DB::table('unit_transport_legs')->whereIn('id', [$scheduled->id, $own->id, $shared->id, $included->id])->orderBy('id')->pluck('charge_type')->all())
            ->toBe(['scheduled', 'own', 'shared', 'included']);

        $migration->up();
    });

    expect($scheduled->fresh()?->charge_type)->toBe(TransportChargeType::PerPerson)
        ->and($own->fresh()?->charge_type)->toBe(TransportChargeType::Own)
        ->and($shared->fresh()?->charge_type)->toBe(TransportChargeType::PerPerson)
        ->and($included->fresh()?->charge_type)->toBe(TransportChargeType::Included);
});

test('the charter price moves onto the boat routes, and a charter leg takes the route serving its direction', function () {
    $setup = sailingSetup();
    $property = $setup['property'];
    $charter = ChargeItem::factory()->for($property)->create(['charging_unit' => ChargingUnit::PerItem, 'default_amount' => '280.00']);
    $kept = ChargeItem::factory()->for($property)->create(['charging_unit' => ChargingUnit::PerItem]);
    $inRoute = $setup['departure']->route;
    $outRoute = TransportRoute::factory()->for($property)->create(['name' => 'Labuan']);
    TransportDeparture::factory()->for($property)->out()->create(['transport_route_id' => $outRoute->id, 'leaves_at' => '16:00', 'arrives_at' => '16:45']);
    $in = UnitTransportLeg::factory()->charter()->create(['property_id' => $property->id, 'reservation_unit_id' => sailingUnit($property)->id]);
    $out = UnitTransportLeg::factory()->charter()->out()->create(['property_id' => $property->id, 'reservation_unit_id' => sailingUnit($property)->id]);

    atTransportMigration(CHARGE_TYPE_MIGRATION, function ($migration) use ($property, $charter, $kept, $outRoute) {
        $migration->down();
        DB::table('property_settings')->where('property_id', $property->id)->update(['charter_charge_item_id' => $charter->id]);
        DB::table('transport_routes')->where('id', $outRoute->id)->update(['private_charge_item_id' => $kept->id]);
        $migration->up();
    });

    expect(Schema::hasColumn('property_settings', 'charter_charge_item_id'))->toBeFalse()
        ->and($inRoute->refresh()->private_charge_item_id)->toBe($charter->id)
        ->and($outRoute->refresh()->private_charge_item_id)->toBe($kept->id)
        ->and($in->fresh()?->transport_route_id)->toBe($inRoute->id)
        ->and($out->fresh()?->transport_route_id)->toBe($outRoute->id);
});

test('a charter leg keeps no route when several boat routes serve its direction', function () {
    $setup = sailingSetup();
    $property = $setup['property'];
    $second = TransportRoute::factory()->for($property)->create(['name' => 'Second jetty']);
    TransportDeparture::factory()->for($property)->create(['transport_route_id' => $second->id, 'direction' => TransportDirection::In, 'leaves_at' => '13:00', 'arrives_at' => '13:45']);
    $leg = UnitTransportLeg::factory()->charter()->create(['property_id' => $property->id, 'reservation_unit_id' => sailingUnit($property)->id]);

    atTransportMigration(CHARGE_TYPE_MIGRATION, function ($migration) {
        $migration->down();
        $migration->up();
    });

    expect($leg->fresh()?->transport_route_id)->toBeNull();
});

test('road routes become two-way and a departure value equal to its route\'s is cleared', function () {
    $setup = sailingSetup();
    $route = $setup['departure']->route;
    $route->update(['seats' => 20]);
    $fixture = transferFixture();

    atTransportMigration(CHARGE_TYPE_MIGRATION, function ($migration) use ($fixture) {
        $migration->down();
        DB::table('transport_routes')->where('id', $fixture['in']->id)->update(['direction' => 'in']);
        $migration->up();
    });

    expect(Schema::hasColumn('transport_routes', 'direction'))->toBeFalse()
        ->and($setup['departure']->fresh()?->seats)->toBeNull()
        ->and($setup['departure']->fresh()?->default_vehicle_id)->toBe($setup['boat']->id);
});

test('a boat leg is charged per person with a departure, privately with a route or none, or on its own boat', function () {
    $setup = sailingSetup();
    $property = $setup['property'];
    $row = ['property_id' => $property->id, 'reservation_unit_id' => sailingUnit($property)->id, 'mode' => 'boat', 'direction' => 'in', 'created_at' => now(), 'updated_at' => now()];

    expect(fn () => DB::transaction(fn () => DB::table('unit_transport_legs')->insert([...$row, 'charge_type' => 'per_person'])))->toThrow(Exception::class)
        ->and(fn () => DB::transaction(fn () => DB::table('unit_transport_legs')->insert([...$row, 'charge_type' => 'own', 'transport_route_id' => $setup['departure']->transport_route_id])))->toThrow(Exception::class)
        ->and(fn () => DB::transaction(fn () => DB::table('unit_transport_legs')->insert([...$row, 'charge_type' => 'included'])))->toThrow(Exception::class);

    DB::table('unit_transport_legs')->insert([...$row, 'charge_type' => 'private', 'transport_route_id' => $setup['departure']->transport_route_id]);

    expect(UnitTransportLeg::query()->where('charge_type', 'private')->count())->toBe(1);
});
