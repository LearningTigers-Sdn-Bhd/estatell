<?php

namespace App\Services\Reservations;

use App\Actions\FrontDesk\StayChoices;
use App\Data\Reservations\StayEffectData;
use App\Models\ReservationUnit;
use App\Services\Facilities\FacilityBookingStayPlan;
use App\Services\Facilities\FacilityStayChange;
use App\Services\FrontDesk\AddOnStayChange;
use App\Services\FrontDesk\AddOnStayPlan;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * What new stay dates do to a reservation's facility bookings and dated add-ons, read from the plans `ChangeUnitDates`
 * applies (`FacilityBookingStayPlan`, `AddOnStayPlan`). The Change dates previews list it as rows staff can change
 * (`effects`), and `StayChoiceCheck` reads it with the staff choices. Only the bookings and add-ons that change are
 * listed.
 */
class StayChangePreview
{
    public function __construct(
        private FacilityBookingStayPlan $facilityPlan,
        private AddOnStayPlan $addOnPlan,
    ) {}

    /**
     * The rows for the form. `$canChooseActivities` (the user may book activities) makes the activity rows editable.
     *
     * @param  list<array{0: ReservationUnit, 1: CarbonImmutable, 2: CarbonImmutable}>  $changes  Each unit with its new arrival and departure.
     * @return list<StayEffectData>
     */
    public function effects(int $reservationId, array $changes, CarbonInterface $businessDate, bool $followArrival = true, bool $canChooseActivities = false): array
    {
        $today = CarbonImmutable::instance($businessDate)->toDateString();
        [$facilityChanges, $addOnChanges] = $this->changes($reservationId, $changes, $businessDate, $followArrival);
        $rows = [];

        foreach ($facilityChanges as $change) {
            $rows[] = new StayEffectData(
                'activity',
                $change->booking->id,
                $change->label(),
                $change->booking->booking_date->toDateString(),
                $change->outcome,
                $change->outcome === FacilityStayChange::MOVE ? $change->to : null,
                $change->describe(),
                $canChooseActivities && $change->reason !== FacilityStayChange::REASON_POSTED,
                $today,
                null,
            );
        }

        foreach ($addOnChanges as [$change, $arrival, $departure]) {
            $rows[] = new StayEffectData(
                'add_on',
                $change->addOn->id,
                $change->label(),
                (string) $change->addOn->service_date?->toDateString(),
                $change->outcome,
                $change->to,
                $change->describe(),
                true,
                max($arrival->toDateString(), $today),
                $departure->toDateString(),
            );
        }

        return $rows;
    }

    /**
     * The plans for the new dates, with the staff choices when given. Each add-on change comes with its unit's new
     * arrival and departure.
     *
     * @param  list<array{0: ReservationUnit, 1: CarbonImmutable, 2: CarbonImmutable}>  $changes
     * @return array{0: list<FacilityStayChange>, 1: list<array{0: AddOnStayChange, 1: CarbonImmutable, 2: CarbonImmutable}>}
     */
    public function changes(int $reservationId, array $changes, CarbonInterface $businessDate, bool $followArrival = true, ?StayChoices $choices = null): array
    {
        $after = [];
        $addOns = [];

        foreach ($changes as [$unit, $arrival, $departure]) {
            $after[$unit->id] = [$arrival->toDateString(), $departure->toDateString()];

            foreach ($this->addOnPlan->plan($unit, $arrival, $departure, $businessDate, $followArrival, $choices) as $change) {
                $addOns[] = [$change, $arrival, $departure];
            }
        }

        return [$this->facilityPlan->plan($reservationId, [], $after, $businessDate, $followArrival, $choices), $addOns];
    }
}
