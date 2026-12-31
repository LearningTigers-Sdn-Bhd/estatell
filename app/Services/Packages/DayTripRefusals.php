<?php

namespace App\Services\Packages;

use App\Actions\Packages\DayTripResult;
use App\Actions\Packages\PackageBookingResult;
use App\Services\Facilities\FacilityBookingRefusals;

/**
 * Turns a refusal of `AddDayTrip` into an error of the Add day trip Sheet, keyed by its field, or `form`.
 */
class DayTripRefusals
{
    public function __construct(private FacilityBookingRefusals $facilityRefusals) {}

    /**
     * @return array<string, string>
     */
    public function errors(DayTripResult $result): array
    {
        if ($result->tour !== null) {
            return $this->facilityRefusals->errors($result->tour);
        }

        return match ($result->refusal) {
            DayTripResult::REFUSAL_ACCESS_DENIED => ['property_id' => $result->lodgeName === null
                ? __('Pick a lodge of this group.')
                : __('You cannot book day trips at :lodge. Ask its owner for access to non-room reservations and facility bookings.', ['lodge' => $result->lodgeName])],
            PackageBookingResult::REFUSAL_RESERVATION_NOT_LIVE => ['form' => __('This booking has no live rooms, so it takes no day trip.')],
            PackageBookingResult::REFUSAL_TRIP_INVOICE_ISSUED => ['form' => __('The trip invoice is issued. Reopen it on the Trip card before you add a day trip.')],
            PackageBookingResult::REFUSAL_TRIP_SUPPLIERS_DIFFER => ['property_id' => __('These lodges are different companies, so they cannot share one invoice. Book the day trip separately.')],
            default => ['form' => __('The day trip could not be booked.')],
        };
    }
}
