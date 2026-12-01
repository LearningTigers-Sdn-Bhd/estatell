<?php

namespace App\Services\Facilities;

use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Services\NightAudit\CurrentBusinessDate;

/**
 * Whether a facility has a Tentative or Confirmed booking from the business date on. Such a booking blocks changing
 * Booked by and moving it between Activities and Facilities. Past bookings do not count.
 * See docs/33-facilities/02-facility-settings.md and docs/33-facilities/07-activities.md#move-between-pages.
 */
class FacilityUpcomingBookings
{
    public function __construct(private CurrentBusinessDate $currentBusinessDate) {}

    public function exist(Facility $facility): bool
    {
        $businessDate = $this->currentBusinessDate->date($facility->property) ?? now()->toImmutable();

        return FacilityBooking::query()
            ->where('property_id', $facility->property_id)
            ->where('facility_id', $facility->id)
            ->live()
            ->whereDate('booking_date', '>=', $businessDate->toDateString())
            ->exists();
    }
}
