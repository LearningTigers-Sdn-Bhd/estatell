<?php

namespace App\Actions\Facilities;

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
     * leaves a trace. See docs/33-facilities/04-facility-bookings.md#stay-date-changes.
     */
    public function __invoke(?User $actor, ReservationUnit $unit, string $previousArrival, string $previousDeparture, CarbonInterface $businessDate, bool $followArrival = true): FacilityBookingsMoved
    {
        $facilityIds = FacilityBooking::query()
            ->where('reservation_id', $unit->reservation_id)
            ->live()
            ->lockForUpdate()
            ->pluck('facility_id')
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($facilityIds === []) {
            return FacilityBookingsMoved::none();
        }

        Facility::query()->whereKey($facilityIds)->orderBy('id')->lockForUpdate()->get();

        $changes = $this->plan->plan($unit->reservation_id, [$unit->id => [$previousArrival, $previousDeparture]], [], $businessDate, $followArrival);
        $moved = [];
        $cancelled = [];
        $kept = [];

        foreach ($changes as $change) {
            $booking = $change->booking;

            if ($change->outcome === FacilityStayChange::MOVE) {
                $moved[] = ['facility_booking_id' => $booking->id, 'from' => $booking->booking_date->toDateString(), 'to' => $change->to];
                FacilityBooking::query()->whereKey($booking->id)->update(['booking_date' => $change->to, 'updated_at' => now()]);
            } elseif ($change->outcome === FacilityStayChange::CANCEL) {
                $cancelled[$booking->id] = $change->label();
            } else {
                $kept[] = $change->label();
            }
        }

        if ($cancelled !== []) {
            FacilityBooking::query()->whereKey(array_keys($cancelled))->update([
                'status' => FacilityBookingStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $actor?->id,
                'updated_at' => now(),
            ]);

            activity()
                ->performedOn($unit->reservation)
                ->causedBy($actor)
                ->event('facility_bookings.cancelled')
                ->withProperties(['property_id' => $unit->property_id, 'facility_booking_ids' => array_keys($cancelled), 'reason' => 'after_departure'])
                ->log('Facility bookings cancelled');
        }

        if ($moved !== [] || $kept !== []) {
            activity()
                ->performedOn($unit->reservation)
                ->causedBy($actor)
                ->event('facility_bookings.moved')
                ->withProperties(['property_id' => $unit->property_id, 'reservation_unit_id' => $unit->id, 'bookings' => $moved, 'kept' => $kept])
                ->log('Facility bookings moved with the stay');
        }

        return new FacilityBookingsMoved(count($moved), array_values($cancelled), $kept);
    }
}
