<?php

use App\Enums\BoatMode;
use App\Enums\TransportMode;
use App\Models\BoatTripAddOn;
use App\Models\UnitBoatTrip;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../Support/TransportMigrationHelpers.php';

test('the migration turns boat trips into legs, keeping their ids and fare add-ons', function () {
    $trip = UnitBoatTrip::factory()->create();
    $addOn = BoatTripAddOn::factory()->create(['unit_boat_trip_id' => $trip->id]);

    atTransportMigration('2026_11_30_030419_rename_unit_boat_trips_to_unit_transport_legs', function ($migration) use ($trip, $addOn) {
        $migration->down();

        expect(DB::table('unit_boat_trips')->where('id', $trip->id)->exists())->toBeTrue()
            ->and(DB::table('boat_trip_add_ons')->where('id', $addOn->id)->value('unit_boat_trip_id'))->toBe($trip->id);

        $migration->up();
    });

    expect(Schema::hasTable('unit_boat_trips'))->toBeFalse()
        ->and(Schema::hasTable('boat_trip_add_ons'))->toBeFalse()
        ->and($trip->fresh()?->boat_departure_id)->toBe($trip->boat_departure_id)
        ->and($trip->addOns()->pluck('id')->all())->toBe([$addOn->id]);
});

test('the migration gives every leg the boat mode and keeps the boat mode as its charge type', function () {
    $trip = UnitBoatTrip::factory()->charter()->create();

    atTransportMigration('2026_11_30_030744_add_mode_and_charge_type_to_unit_transport_legs', function ($migration) use ($trip) {
        $migration->down();

        expect(DB::table('unit_transport_legs')->where('id', $trip->id)->value('mode'))->toBe('charter')
            ->and(Schema::hasColumn('unit_transport_legs', 'charge_type'))->toBeFalse();

        $migration->up();
    });

    expect($trip->fresh()?->mode)->toBe(TransportMode::Boat)
        ->and($trip->fresh()?->charge_type)->toBe(BoatMode::Charter);
});

test('a unit has one leg per mode and direction', function () {
    $trip = UnitBoatTrip::factory()->create();
    $row = Arr::except((array) DB::table('unit_transport_legs')->where('id', $trip->id)->first(), ['id']);

    expect(fn () => DB::transaction(fn () => DB::table('unit_transport_legs')->insert($row)))->toThrow(Exception::class)
        ->and(fn () => DB::transaction(fn () => DB::table('unit_transport_legs')->insert([...$row, 'mode' => 'ferry'])))->toThrow(Exception::class);
});
