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
     * locked. It logs nothing: `ChangeUnitDates` adds what changed to its `reservation.unit_dates_changed` entry.
     * See docs/12-reservations/04-add-ons.md.
     */
    public function __invoke(ReservationUnit $unit, CarbonInterface $newArrival, CarbonInterface $newDeparture, CarbonInterface $businessDate, bool $followArrival = true): AddOnsShifted
    {
        return $this->apply($this->plan->plan($unit, $newArrival, $newDeparture, $businessDate, $followArrival));
    }

    /**
     * Apply a plan read earlier. `ChangeUnitDates` reads the plan of an in-house unit before `ProcessEarlyDeparture`,
     * which can still refuse, and applies it after: its rows are then already removed, and only the names are needed.
     *
     * @param  list<AddOnStayChange>  $changes
     */
    public function apply(array $changes): AddOnsShifted
    {
        $moved = 0;
        $kept = [];
        $removed = [];

        foreach ($changes as $change) {
            if ($change->outcome === AddOnStayChange::MOVE) {
                UnitAddOn::query()->whereKey($change->addOn->id)->update(['service_date' => $change->to, 'updated_at' => now()]);
                $moved++;
            } elseif ($change->outcome === AddOnStayChange::REMOVE) {
                UnitAddOn::query()->whereKey($change->addOn->id)->delete();
                $removed[] = $change->label();
            } else {
                $kept[] = $change->label();
            }
        }

        return new AddOnsShifted($moved, array_values(array_unique($kept)), array_values(array_unique($removed)));
    }
}
