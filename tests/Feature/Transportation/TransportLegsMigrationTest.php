<?php

use App\Enums\TransportChargeType;
use App\Enums\TransportMode;
use App\Models\TransportRun;
use App\Models\UnitTransportLeg;
use App\Models\UnitTransportLegAddOn;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../Support/BoatSailingHelpers.php';
require_once __DIR__.'/../Support/TransferHelpers.php';
require_once __DIR__.'/../Support/TransportMigrationHelpers.php';

test('the migration turns boat trips into legs, keeping their ids and fare add-ons', function () {
    $trip = UnitTransportLeg::factory()->create();
    $addOn = UnitTransportLegAddOn::factory()->create(['unit_transport_leg_id' => $trip->id]);

    atTransportMigration('2026_11_30_030419_rename_unit_boat_trips_to_unit_transport_legs', function ($migration) use ($trip, $addOn) {
        $migration->down();

        expect(DB::table('unit_boat_trips')->where('id', $trip->id)->exists())->toBeTrue()
            ->and(DB::table('boat_trip_add_ons')->where('id', $addOn->id)->value('unit_boat_trip_id'))->toBe($trip->id);

        $migration->up();
    });

    expect(Schema::hasTable('unit_boat_trips'))->toBeFalse()
        ->and(Schema::hasTable('boat_trip_add_ons'))->toBeFalse()
        ->and($trip->fresh()?->transport_departure_id)->toBe($trip->transport_departure_id)
        ->and($trip->addOns()->pluck('id')->all())->toBe([$addOn->id]);
});

test('the migration gives every leg the boat mode and keeps the boat mode as its charge type', function () {
    $trip = UnitTransportLeg::factory()->charter()->create();

    atTransportMigration('2026_11_30_030744_add_mode_and_charge_type_to_unit_transport_legs', function ($migration) use ($trip) {
        $migration->down();

        expect(DB::table('unit_transport_legs')->where('id', $trip->id)->value('mode'))->toBe('charter')
            ->and(Schema::hasColumn('unit_transport_legs', 'charge_type'))->toBeFalse();

        $migration->up();
    });

    expect($trip->fresh()?->mode)->toBe(TransportMode::Boat)
        ->and($trip->fresh()?->charge_type)->toBe(TransportChargeType::Private);
});

test('a unit has one leg per mode and direction', function () {
    $trip = UnitTransportLeg::factory()->create();
    $row = Arr::except((array) DB::table('unit_transport_legs')->where('id', $trip->id)->first(), ['id']);

    expect(fn () => DB::transaction(fn () => DB::table('unit_transport_legs')->insert($row)))->toThrow(Exception::class)
        ->and(fn () => DB::transaction(fn () => DB::table('unit_transport_legs')->insert([...$row, 'mode' => 'ferry'])))->toThrow(Exception::class);
});

test('the migration moves transfers and their charge add-ons onto road legs beside the boat legs', function () {
    $fixture = transferFixture();
    $trip = UnitTransportLeg::factory()->create(['property_id' => $fixture['property']->id, 'reservation_unit_id' => $fixture['unit']->id]);
    $transfer = UnitTransportLeg::factory()->road()->create(['property_id' => $fixture['property']->id, 'reservation_unit_id' => $fixture['unit']->id, 'transport_route_id' => $fixture['in']->id, 'charge_type' => TransportChargeType::Private, 'flight_number' => 'AK6231', 'bags' => 3]);
    $addOn = UnitTransportLegAddOn::factory()->create(['unit_transport_leg_id' => $transfer->id]);

    atTransportMigration('2026_11_30_031122_move_unit_transfers_onto_unit_transport_legs', function ($migration) use ($transfer, $addOn) {
        $migration->down();

        expect(DB::table('unit_transfers')->where('id', $transfer->id)->value('mode'))->toBe('private')
            ->and(DB::table('unit_transfer_add_ons')->where('unit_transfer_id', $transfer->id)->value('unit_add_on_id'))->toBe($addOn->unit_add_on_id)
            ->and(DB::table('unit_transport_legs')->where('mode', 'road')->exists())->toBeFalse();

        $migration->up();
    });

    $road = UnitTransportLeg::query()->ofMode(TransportMode::Road)->sole();

    expect(Schema::hasTable('unit_transfers'))->toBeFalse()
        ->and(Schema::hasTable('unit_transfer_add_ons'))->toBeFalse()
        ->and($road->mode)->toBe(TransportMode::Road)
        ->and($road->charge_type)->toBe(TransportChargeType::Private)
        ->and($road->only(['reservation_unit_id', 'flight_number', 'bags']))->toBe(['reservation_unit_id' => $fixture['unit']->id, 'flight_number' => 'AK6231', 'bags' => 3])
        // Routes get new ids when they move onto transport_routes (step 9b).
        ->and($road->transportRoute->name)->toBe('Airport to hotel')
        ->and($road->addOns()->pluck('unit_add_on_id')->all())->toBe([$addOn->unit_add_on_id])
        ->and(UnitTransportLeg::query()->ofMode(TransportMode::Boat)->pluck('id')->all())->toBe([$trip->id]);
});

test('a road leg needs a route and a pick-up time, and a boat leg has no road fields', function () {
    $fixture = transferFixture();
    $transfer = UnitTransportLeg::factory()->road()->create(['property_id' => $fixture['property']->id, 'reservation_unit_id' => $fixture['unit']->id, 'transport_route_id' => $fixture['in']->id]);
    $trip = UnitTransportLeg::factory()->own()->create();
    $update = fn (int $id, array $values) => fn () => DB::transaction(fn () => DB::table('unit_transport_legs')->where('id', $id)->update($values));

    expect($update($transfer->id, ['pickup_time' => null]))->toThrow(Exception::class)
        ->and($update($transfer->id, ['charge_type' => 'own']))->toThrow(Exception::class)
        ->and($update($trip->id, ['flight_number' => 'AK6231']))->toThrow(Exception::class)
        ->and($update($trip->id, ['charge_type' => 'per_person']))->toThrow(Exception::class);
});

test('the migration moves a boat leg\'s sailing into its run and renames the crew columns', function () {
    $setup = sailingSetup();
    $sailing = TransportRun::factory()->forDeparture($setup['departure'])->create();
    $sailing->crew()->attach($setup['razak']->id, ['in_charge' => true]);
    $setup['departure']->crew()->sync([$setup['razak']->id => ['in_charge' => true]]);
    $onSailing = UnitTransportLeg::factory()->create(['property_id' => $setup['property']->id, 'transport_departure_id' => $setup['departure']->id, 'transport_run_id' => $sailing->id]);
    $onMain = UnitTransportLeg::factory()->create(['property_id' => $setup['property']->id, 'transport_departure_id' => $setup['departure']->id]);

    atTransportMigration('2026_11_30_041708_merge_leg_runs_and_rename_crew_columns', function ($migration) use ($onSailing, $sailing) {
        $migration->down();

        expect(DB::table('unit_transport_legs')->where('id', $onSailing->id)->value('boat_sailing_id'))->toBe($sailing->id)
            ->and(DB::table('unit_transport_legs')->where('id', $onSailing->id)->value('transport_run_id'))->toBeNull()
            ->and(DB::table('transport_run_crew')->where('boat_sailing_id', $sailing->id)->count())->toBe(1);

        $migration->up();
    });

    expect(Schema::hasColumn('unit_transport_legs', 'boat_sailing_id'))->toBeFalse()
        ->and($onSailing->fresh()?->transport_run_id)->toBe($sailing->id)
        ->and($onMain->fresh()?->transport_run_id)->toBeNull()
        ->and($sailing->crew()->pluck('transport_crew.id')->all())->toBe([$setup['razak']->id])
        ->and($setup['departure']->crew()->pluck('transport_crew.id')->all())->toBe([$setup['razak']->id]);
});

test('the migration renames the departure column on legs and runs, keeping every value', function () {
    $setup = sailingSetup();
    $sailing = TransportRun::factory()->forDeparture($setup['departure'])->create();
    $trip = UnitTransportLeg::factory()->create(['property_id' => $setup['property']->id, 'transport_departure_id' => $setup['departure']->id]);

    atTransportMigration('2026_11_30_042146_rename_boat_departure_id_on_legs_and_runs', function ($migration) use ($trip, $sailing, $setup) {
        $migration->down();

        expect(DB::table('unit_transport_legs')->where('id', $trip->id)->value('boat_departure_id'))->toBe($setup['departure']->id)
            ->and(DB::table('transport_runs')->where('id', $sailing->id)->value('boat_departure_id'))->toBe($setup['departure']->id);

        $migration->up();
    });

    expect(Schema::hasColumn('unit_transport_legs', 'boat_departure_id'))->toBeFalse()
        ->and(Schema::hasColumn('transport_runs', 'boat_departure_id'))->toBeFalse()
        ->and($trip->fresh()?->boatDeparture?->id)->toBe($setup['departure']->id)
        ->and($sailing->fresh()?->boatDeparture?->id)->toBe($setup['departure']->id);
});

test('the migration renames the vehicle columns on runs and departures, keeping every value', function () {
    $setup = sailingSetup();
    $setup['departure']->update(['default_vehicle_id' => $setup['boat']->id]);
    $sailing = TransportRun::factory()->forDeparture($setup['departure'])->create(['vehicle_id' => $setup['spare']->id]);

    atTransportMigration('2026_11_30_042855_rename_vehicle_columns_on_runs_and_departures', function ($migration) use ($sailing, $setup) {
        $migration->down();

        expect(DB::table('transport_runs')->where('id', $sailing->id)->value('boat_id'))->toBe($setup['spare']->id)
            ->and(DB::table('transport_departures')->where('id', $setup['departure']->id)->value('default_boat_id'))->toBe($setup['boat']->id);

        $migration->up();
    });

    expect(Schema::hasColumn('transport_runs', 'boat_id'))->toBeFalse()
        ->and($sailing->fresh()?->boat?->id)->toBe($setup['spare']->id)
        ->and($sailing->fresh()?->vehicle?->id)->toBe($setup['spare']->id)
        ->and($setup['departure']->fresh()?->defaultBoat?->id)->toBe($setup['boat']->id);
});
