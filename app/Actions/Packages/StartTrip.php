<?php

namespace App\Actions\Packages;

use App\Enums\PackageStayRole;
use App\Models\PackageStay;
use App\Models\Reservation;
use App\Models\Trip;
use Illuminate\Support\Str;

class StartTrip
{
    /**
     * The trip of the reservation, made when it has none: a reservation in no trip becomes the lead of a new trip with
     * its lodge as the trip lodge, and a package booked before trips had a row of their own gets one. The caller runs it
     * in the transaction that adds to the trip. See docs/09-packages/04-cross-property-packages.md#trips.
     */
    public function __invoke(Reservation $reservation): Trip
    {
        $own = PackageStay::query()->where('reservation_id', $reservation->id)->first();

        if ($own !== null) {
            return Trip::query()->find($own->package_group_id)
                ?? Trip::query()->create(['id' => $own->package_group_id, 'property_id' => $own->selling_property_id, 'lead_reservation_id' => $own->selling_reservation_id]);
        }

        $trip = Trip::query()->create(['id' => (string) Str::uuid(), 'property_id' => $reservation->property_id, 'lead_reservation_id' => $reservation->id]);
        PackageStay::query()->create([
            'package_group_id' => $trip->id,
            'selling_reservation_id' => $reservation->id,
            'selling_property_id' => $reservation->property_id,
            'reservation_id' => $reservation->id,
            'property_id' => $reservation->property_id,
            'role' => PackageStayRole::Stay,
            'leg_order' => 1,
        ]);

        return $trip;
    }
}
