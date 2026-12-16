<?php

namespace App\Services\Reservations;

use App\Actions\FrontDesk\StayChoiceRefusal;
use App\Actions\FrontDesk\StayChoices;
use App\Models\ReservationUnit;
use App\Services\Facilities\FacilityStayChange;
use App\Services\FrontDesk\AddOnStayChange;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Whether the staff choices of a Change dates form can apply to the new dates, read only. `ChangeUnitDates` and
 * `ChangeGroupDates` ask before they save anything, with the reservation's bookings and facilities locked, so nothing
 * is saved when a choice is refused. The first problem wins:
 *
 * - an activity moved to a full date without `overbook`, or to a date before the business date;
 * - an add-on moved to, or kept on, a date outside the new stay;
 * - a choice for a booking or add-on the change no longer touches (it changed since the form opened).
 */
class StayChoiceCheck
{
    public function __construct(private StayChangePreview $preview) {}

    /**
     * @param  list<array{0: ReservationUnit, 1: CarbonImmutable, 2: CarbonImmutable}>  $changes  Each unit with its new arrival and departure.
     */
    public function refusal(int $reservationId, array $changes, CarbonInterface $businessDate, bool $followArrival, StayChoices $choices): ?StayChoiceRefusal
    {
        [$facilityChanges, $addOnChanges] = $this->preview->changes($reservationId, $changes, $businessDate, $followArrival, $choices);
        $seenActivities = [];
        $seenAddOns = [];

        foreach ($facilityChanges as $change) {
            if (! $change->chosen) {
                continue;
            }

            $seenActivities[$change->booking->id] = true;
            $date = CarbonImmutable::parse((string) $change->to)->translatedFormat('j M');

            if ($change->problem === FacilityStayChange::PROBLEM_FULL) {
                return new StayChoiceRefusal('stay_choices.activity_'.$change->booking->id, __(':booking is full on :date. Tick Overbook to book it anyway.', ['booking' => $change->label(), 'date' => $date]));
            }

            if ($change->problem === FacilityStayChange::PROBLEM_PAST) {
                return new StayChoiceRefusal('stay_choices.activity_'.$change->booking->id, __(':booking cannot move to :date: that date has passed.', ['booking' => $change->label(), 'date' => $date]));
            }
        }

        foreach ($addOnChanges as [$change, $arrival, $departure]) {
            if (! $change->chosen) {
                continue;
            }

            $seenAddOns[$change->addOn->id] = true;

            if ($change->problem === AddOnStayChange::PROBLEM_OUTSIDE) {
                return new StayChoiceRefusal('stay_choices.add_on_'.$change->addOn->id, __(':addOn must be on a date from :from to :until.', [
                    'addOn' => $change->label(),
                    'from' => max($arrival, CarbonImmutable::instance($businessDate))->translatedFormat('j M'),
                    'until' => $departure->translatedFormat('j M'),
                ]));
            }
        }

        if (array_diff_key($choices->activities, $seenActivities) !== [] || array_diff_key($choices->addOns, $seenAddOns) !== []) {
            return new StayChoiceRefusal('stay_choices', __('Activities or add-ons changed since this form opened. Close it and try again.'));
        }

        return null;
    }
}
