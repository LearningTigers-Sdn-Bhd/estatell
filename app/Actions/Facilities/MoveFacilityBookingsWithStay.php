<?php

namespace App\Actions\Facilities;

use App\Enums\UnitStatus;
use App\Models\FacilityBooking;
use App\Models\FolioLine;
use App\Models\ReservationUnit;
use App\Models\User;
use App\Services\Facilities\FacilityAvailability;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class MoveFacilityBookingsWithStay
{
    public function __construct(private FacilityAvailability $availability) {}

    /**
     * The earliest arrival of the reservation's units that are not Cancelled or No-show, `Y-m-d`. `ChangeUnitDates`
     * reads it before it saves the new dates and passes it back to `__invoke`.
     */
    public function earliestArrival(int $reservationId): ?string
    {
        $date = ReservationUnit::query()
            ->where('reservation_id', $reservationId)
            ->whereNotIn('status', [UnitStatus::Cancelled->value, UnitStatus::NoShow->value])
            ->min('arrival_date');

        return $date === null ? null : CarbonImmutable::parse($date)->toDateString();
    }

    /**
     * Move the reservation's live facility bookings with a unit whose arrival moved, so an activity on the second day
     * of the stay is still on the second day. A booking charged to this unit's Unit folio moves by the days the unit's
     * arrival moved. A booking on a folio of the whole reservation (Master, company, third party) moves by the days the
     * reservation's earliest arrival moved; in a group change each unit runs this in turn, so those bookings move once,
     * when the earliest arrival changes. A booking on another unit's folio stays.
     *
     * A booking stays on its date, and is listed in `kept`, when it is already on the folio (staff cancel and book
     * again), when the new date is before the business date, or when the facility is full at the new date
     * (`FacilityAvailability`). A booking dated before the business date has passed and stays without a word. The
     * price, time and folio never change. Run it inside the caller's transaction, after the unit's dates are saved.
     * Logs one `facility_bookings.moved` on the reservation, with the moved and the kept bookings, when there were any,
     * so a change from a channel, which shows no message, still leaves a trace.
     * See docs/33-facilities/04-facility-bookings.md#stay-date-changes.
     */
    public function __invoke(?User $actor, ReservationUnit $unit, string $previousArrival, ?string $previousEarliestArrival, CarbonInterface $businessDate): FacilityBookingsMoved
    {
        $unitShift = (int) CarbonImmutable::parse($previousArrival)->diffInDays($unit->arrival_date->toImmutable()->startOfDay(), false);
        $earliest = $this->earliestArrival($unit->reservation_id);
        $reservationShift = $previousEarliestArrival === null || $earliest === null
            ? 0
            : (int) CarbonImmutable::parse($previousEarliestArrival)->diffInDays(CarbonImmutable::parse($earliest), false);

        if ($unitShift === 0 && $reservationShift === 0) {
            return FacilityBookingsMoved::none();
        }

        $bookings = FacilityBooking::query()
            ->where('reservation_id', $unit->reservation_id)
            ->live()
            ->with(['facility', 'folio'])
            ->orderBy('booking_date')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $today = CarbonImmutable::instance($businessDate)->startOfDay();
        $moved = [];
        $kept = [];

        // Later bookings first when the stay moves later (earlier first when it moves earlier), so a booking never
        // clashes with one of the same stay that is about to move away from its slot.
        $laterFirst = $unitShift + $reservationShift > 0;
        $ordered = $laterFirst ? $bookings->reverse() : $bookings;

        foreach ($ordered as $booking) {
            /** @var FacilityBooking $booking */
            $folioUnitId = $booking->folio?->reservation_unit_id;
            $shift = match (true) {
                $folioUnitId === $unit->id => $unitShift,
                $folioUnitId === null => $reservationShift,
                default => 0,
            };

            if ($shift === 0) {
                continue;
            }

            $from = $booking->booking_date->toImmutable()->startOfDay();
            $to = $from->addDays($shift);
            $label = $booking->facility->name.' · '.$from->translatedFormat('j M');

            if ($from->lt($today)) {
                continue;
            }

            if ($to->lt($today)
                || FolioLine::query()->where('idempotency_key', 'facility:'.$booking->id)->exists()
                || $this->availability->refusalFor($booking->facility, $to->toDateString(), $booking->starts_at, $booking->ends_at, $booking->quantity, $booking->id, [], $booking->private) !== null) {
                $kept[] = $label;

                continue;
            }

            $booking->forceFill(['booking_date' => $to->toDateString()])->save();
            $moved[] = ['facility_booking_id' => $booking->id, 'from' => $from->toDateString(), 'to' => $to->toDateString()];
        }

        if ($moved !== [] || $kept !== []) {
            activity()
                ->performedOn($unit->reservation)
                ->causedBy($actor)
                ->event('facility_bookings.moved')
                ->withProperties(['property_id' => $unit->property_id, 'reservation_unit_id' => $unit->id, 'bookings' => $moved, 'kept' => $kept])
                ->log('Facility bookings moved with the stay');
        }

        return new FacilityBookingsMoved(count($moved), $laterFirst ? array_reverse($kept) : $kept);
    }
}
