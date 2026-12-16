<?php

namespace App\Actions\Facilities;

use App\Actions\FrontDesk\StayChoices;
use App\Enums\FacilityBookingStatus;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\ReservationUnit;
use App\Models\User;
use App\Services\Facilities\FacilityBookingStayPlan;
use App\Services\Facilities\FacilityStayChange;
use Carbon\CarbonInterface;

class MoveFacilityBookingsWithStay
{
    public function __construct(private FacilityBookingStayPlan $plan) {}

    /**
     * Apply `FacilityBookingStayPlan` after a unit's dates changed: move the bookings that follow the new arrival,
     * cancel those that fall after the new departure, and leave the rest. `ChangeUnitDates` and `CheckOutAsDayUse` call
     * it inside their transaction, after the unit's new dates are saved, with its dates before the change. In a group
     * change each unit runs it in turn, so a booking of the whole reservation moves once, when the reservation's stay
     * changes. The reservation's bookings and their facilities are locked first. The time, price and folio never change.
     * Logs `facility_bookings.moved` on the reservation (the moved bookings, from and to, and those kept) and
     * `facility_bookings.cancelled`, each when there were any, so a change from a channel, which shows no message, still
     * leaves a trace.
     *
     * `$choices` (`StayChoices`) set the bookings staff picked, already checked by `ChangeUnitDates`: a chosen move may
     * overbook. Each entry of the logs says whether staff chose it (`chosen`), and bookings cancelled by choice are
     * logged with the reason `staff_choice`. See docs/33-facilities/04-facility-bookings.md#stay-date-changes.
     */
    public function __invoke(?User $actor, ReservationUnit $unit, string $previousArrival, string $previousDeparture, CarbonInterface $businessDate, bool $followArrival = true, ?StayChoices $choices = null): FacilityBookingsMoved
    {
        if (! $this->lock($unit->reservation_id)) {
            return FacilityBookingsMoved::none();
        }

        $changes = $this->plan->plan($unit->reservation_id, [$unit->id => [$previousArrival, $previousDeparture]], [], $businessDate, $followArrival, $choices);
        $moved = [];
        $cancelled = [];
        $kept = [];
        $chosen = 0;

        foreach ($changes as $change) {
            $booking = $change->booking;

            if ($change->chosen) {
                $choices?->settleActivity($booking->id);
                $chosen++;
            }

            if ($change->outcome === FacilityStayChange::MOVE) {
                $moved[] = ['facility_booking_id' => $booking->id, 'from' => $booking->booking_date->toDateString(), 'to' => $change->to, 'chosen' => $change->chosen];
                FacilityBooking::query()->whereKey($booking->id)->update(['booking_date' => $change->to, 'updated_at' => now()]);
            } elseif ($change->outcome === FacilityStayChange::CANCEL) {
                $cancelled[$change->chosen ? 'staff_choice' : 'after_departure'][$booking->id] = $change->label();
            } else {
                $kept[] = ['label' => $change->label(), 'chosen' => $change->chosen];
            }
        }

        foreach ($cancelled as $reason => $bookings) {
            FacilityBooking::query()->whereKey(array_keys($bookings))->update([
                'status' => FacilityBookingStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $actor?->id,
                'updated_at' => now(),
            ]);

            activity()
                ->performedOn($unit->reservation)
                ->causedBy($actor)
                ->event('facility_bookings.cancelled')
                ->withProperties(['property_id' => $unit->property_id, 'facility_booking_ids' => array_keys($bookings), 'reason' => $reason])
                ->log('Facility bookings cancelled');
        }

        if ($moved !== [] || $kept !== []) {
            activity()
                ->performedOn($unit->reservation)
                ->causedBy($actor)
                ->event('facility_bookings.moved')
                ->withProperties(['property_id' => $unit->property_id, 'reservation_unit_id' => $unit->id, 'bookings' => $moved, 'kept' => array_column($kept, 'label'), 'kept_chosen' => array_column(array_filter($kept, fn (array $one): bool => $one['chosen']), 'label')])
                ->log('Facility bookings moved with the stay');
        }

        return new FacilityBookingsMoved(
            count(array_filter($moved, fn (array $one): bool => ! $one['chosen'])),
            array_values($cancelled['after_departure'] ?? []),
            array_column(array_filter($kept, fn (array $one): bool => ! $one['chosen']), 'label'),
            $chosen,
        );
    }

    /**
     * Lock the reservation's live facility bookings, then their facilities in id order. False when it has none.
     * `ChangeUnitDates` locks them before it checks the staff choices, so the check and the moves see the same room.
     */
    public function lock(int $reservationId): bool
    {
        $facilityIds = FacilityBooking::query()
            ->where('reservation_id', $reservationId)
            ->live()
            ->lockForUpdate()
            ->pluck('facility_id')
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($facilityIds === []) {
            return false;
        }

        Facility::query()->whereKey($facilityIds)->orderBy('id')->lockForUpdate()->get();

        return true;
    }
}
