<?php

namespace App\Actions\FrontDesk;

use App\Models\ReservationUnit;
use App\Models\UnitAddOn;
use App\Services\FrontDesk\AddOnStayChange;
use App\Services\FrontDesk\AddOnStayPlan;
use Carbon\CarbonInterface;

class ShiftAddOnsWithStay
{
    public function __construct(private AddOnStayPlan $plan) {}

    /**
     * Apply `AddOnStayPlan` to a unit's dated add-ons that are not nightly: move, keep or remove each one. Before, a
     * moved stay removed them without a word. `ChangeUnitDates` calls it inside its transaction, before it saves the
     * new dates and before `ProcessEarlyDeparture` removes the rows a shorter stay no longer uses, with the unit
     * locked. `$choices` (`StayChoices`) set the rows staff picked, already checked by `ChangeUnitDates`. It logs nothing:
     * `ChangeUnitDates` adds what changed to its `reservation.unit_dates_changed` entry.
     * See docs/12-reservations/04-add-ons.md.
     */
    public function __invoke(ReservationUnit $unit, CarbonInterface $newArrival, CarbonInterface $newDeparture, CarbonInterface $businessDate, bool $followArrival = true, ?StayChoices $choices = null): AddOnsShifted
    {
        $moved = 0;
        $kept = [];
        $removed = [];
        $chosen = 0;

        foreach ($this->plan->plan($unit, $newArrival, $newDeparture, $businessDate, $followArrival, $choices) as $change) {
            if ($change->chosen) {
                $choices?->settleAddOn($change->addOn->id);
                $chosen++;
            }

            if ($change->outcome === AddOnStayChange::MOVE) {
                UnitAddOn::query()->whereKey($change->addOn->id)->update(['service_date' => $change->to, 'updated_at' => now()]);
                $moved += $change->chosen ? 0 : 1;
            } elseif ($change->outcome === AddOnStayChange::REMOVE) {
                UnitAddOn::query()->whereKey($change->addOn->id)->delete();
                $removed[] = $change->chosen ? null : $change->label();
            } else {
                $kept[] = $change->chosen ? null : $change->label();
            }
        }

        return new AddOnsShifted(
            $moved,
            array_values(array_unique(array_filter($kept))),
            array_values(array_unique(array_filter($removed))),
            $chosen,
        );
    }
}
