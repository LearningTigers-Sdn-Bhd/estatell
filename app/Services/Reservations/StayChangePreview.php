<?php

namespace App\Services\Reservations;

use App\Models\ReservationUnit;
use App\Services\Facilities\FacilityBookingStayPlan;
use App\Services\Facilities\FacilityStayChange;
use App\Services\FrontDesk\AddOnStayChange;
use App\Services\FrontDesk\AddOnStayPlan;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The lines the Change dates previews show about facility bookings and dated add-ons ("River cruise · 16 Oct moves to
 * 19 Oct"), read from the plans `ChangeUnitDates` applies (`FacilityBookingStayPlan`, `AddOnStayPlan`). Only the
 * bookings and add-ons that change are listed.
 */
class StayChangePreview
{
    public function __construct(
        private FacilityBookingStayPlan $facilityPlan,
        private AddOnStayPlan $addOnPlan,
    ) {}

    /**
     * @param  list<array{0: ReservationUnit, 1: CarbonImmutable, 2: CarbonImmutable}>  $changes  Each unit with its new arrival and departure.
     * @return list<string>
     */
    public function lines(int $reservationId, array $changes, CarbonInterface $businessDate, bool $followArrival = true): array
    {
        $after = [];
        $lines = [];

        foreach ($changes as [$unit, $arrival, $departure]) {
            $after[$unit->id] = [$arrival->toDateString(), $departure->toDateString()];
        }

        foreach ($this->facilityPlan->plan($reservationId, [], $after, $businessDate, $followArrival) as $change) {
            /** @var FacilityStayChange $change */
            $lines[] = $change->describe();
        }

        foreach ($changes as [$unit, $arrival, $departure]) {
            foreach ($this->addOnPlan->plan($unit, $arrival, $departure, $businessDate, $followArrival) as $change) {
                /** @var AddOnStayChange $change */
                $lines[] = $change->describe();
            }
        }

        return array_values(array_unique($lines));
    }
}
