<?php

use App\Models\BoatTripAddOn;
use App\Models\UnitBoatTrip;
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
