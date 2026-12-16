<?php

namespace App\Services\Facilities;

use App\Actions\FrontDesk\StayChoices;
use App\Enums\UnitStatus;
use App\Models\FacilityBooking;
use App\Models\FolioLine;
use App\Models\ReservationUnit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * What new stay dates do to a reservation's live facility bookings, read only. `MoveFacilityBookingsWithStay` applies
 * it and the Change dates previews show it. See docs/33-facilities/04-facility-bookings.md#stay-date-changes.
 *
 * A booking charged to a Unit folio follows that unit's stay. A booking on a folio of the whole reservation (Master,
 * company, third party) follows the reservation's stay: the earliest arrival to the latest departure of its units
 * that are not Cancelled or No-show.
 *
 * - When the arrival moves, the booking moves by the same number of days (not with `$followArrival` false: a guest
 *   who came before the booked arrival keeps their bookings).
 * - A booking that was inside the old stay (arrival to departure day) and would land after the new departure is
 *   cancelled: the guest is gone by then.
 * - A booking stays on its date when it is already on the folio, when the new date is before the business date, or
 *   when the facility is full at the new date. A posted booking after the new departure stays too, for staff to reverse.
 * - A booking dated before the business date has passed and is left out.
 *
 * A staff choice (`StayChoices`) takes the place of all this for an unposted booking: move to the chosen date, keep,
 * or cancel. Chosen moves get their room first, so the suggested moves fit around them. A chosen date before the
 * business date, or one that is full without `overbook`, is marked as a problem.
 */
class FacilityBookingStayPlan
{
    public function __construct(private FacilityAvailability $availability) {}

    /**
     * `$before` and `$after` give units other dates than the saved ones, `[unit id => [arrival, departure]]` (`Y-m-d`):
     * the preview passes the new dates in `$after`; the Action, which runs after the unit is saved, passes the old
     * dates in `$before`.
     *
     * @param  array<int, array{0: string, 1: string}>  $before
     * @param  array<int, array{0: string, 1: string}>  $after
     * @return list<FacilityStayChange>
     */
    public function plan(int $reservationId, array $before, array $after, CarbonInterface $businessDate, bool $followArrival = true, ?StayChoices $choices = null): array
    {
        $units = ReservationUnit::query()
            ->where('reservation_id', $reservationId)
            ->whereNotIn('status', [UnitStatus::Cancelled->value, UnitStatus::NoShow->value])
            ->get(['id', 'arrival_date', 'departure_date']);
        $old = [];
        $new = [];

        foreach ($units as $unit) {
            $saved = [$unit->arrival_date->toDateString(), $unit->departure_date->toDateString()];
            $old[$unit->id] = $before[$unit->id] ?? $saved;
            $new[$unit->id] = $after[$unit->id] ?? $saved;
        }

        if ($old === [] || $old === $new) {
            return [];
        }

        $today = CarbonImmutable::instance($businessDate)->toDateString();
        $bookings = FacilityBooking::query()
            ->where('reservation_id', $reservationId)
            ->live()
            ->whereDate('booking_date', '>=', $today)
            ->with(['facility', 'folio:id,reservation_unit_id'])
            ->orderBy('booking_date')
            ->orderBy('id')
            ->get();

        if ($bookings->isEmpty()) {
            return [];
        }

        $posted = FolioLine::query()
            ->whereIn('idempotency_key', $bookings->map(fn (FacilityBooking $booking): string => 'facility:'.$booking->id)->all())
            ->pluck('idempotency_key')
            ->flip();
        $reservationOld = $this->stay($old);
        $reservationNew = $this->stay($new);
        $changes = [];
        $moves = [];
        $chosenMoves = [];

        foreach ($bookings as $booking) {
            /** @var FacilityBooking $booking */
            $unitId = $booking->folio?->reservation_unit_id;

            if (($unitId !== null && ! isset($old[$unitId])) || $choices?->isActivitySettled($booking->id)) {
                continue;
            }

            [$oldArrival, $oldDeparture] = $unitId === null ? $reservationOld : $old[$unitId];
            [$newArrival, $newDeparture] = $unitId === null ? $reservationNew : $new[$unitId];
            $shift = $followArrival ? (int) CarbonImmutable::parse($oldArrival)->diffInDays(CarbonImmutable::parse($newArrival), false) : 0;
            $date = $booking->booking_date->toDateString();
            $to = CarbonImmutable::parse($date)->addDays($shift)->toDateString();
            $isPosted = isset($posted['facility:'.$booking->id]);
            $choice = $isPosted ? null : $choices?->activity($booking->id);

            if ($choice !== null) {
                $chosenDate = (string) $choice['date'];
                $changes[$booking->id] = match (true) {
                    $choice['outcome'] === StayChoices::DROP => new FacilityStayChange($booking, FacilityStayChange::CANCEL, chosen: true),
                    $choice['outcome'] === StayChoices::KEEP || $chosenDate === $date => new FacilityStayChange($booking, FacilityStayChange::KEEP, $date, chosen: true),
                    $chosenDate < $today => new FacilityStayChange($booking, FacilityStayChange::MOVE, $chosenDate, chosen: true, problem: FacilityStayChange::PROBLEM_PAST),
                    default => null,
                };

                if ($changes[$booking->id] === null) {
                    $chosenMoves[] = [$booking, $chosenDate, $choice['overbook']];
                }

                continue;
            }

            if ($date >= $oldArrival && $date <= $oldDeparture && $to > $newDeparture) {
                $changes[$booking->id] = $isPosted
                    ? new FacilityStayChange($booking, FacilityStayChange::KEEP, $date, FacilityStayChange::REASON_POSTED)
                    : new FacilityStayChange($booking, FacilityStayChange::CANCEL);
            } elseif ($shift !== 0) {
                $changes[$booking->id] = match (true) {
                    $to < $today => new FacilityStayChange($booking, FacilityStayChange::KEEP, $to, FacilityStayChange::REASON_PAST),
                    $isPosted => new FacilityStayChange($booking, FacilityStayChange::KEEP, $to, FacilityStayChange::REASON_POSTED),
                    default => null,
                };

                if ($changes[$booking->id] === null) {
                    $moves[] = [$booking, $to, $shift];
                }
            }
        }

        // Check room at the new dates as if the moves ran one by one, later dates first when the stay moves later (earlier
        // first when it moves earlier), so a booking can take the slot one of the same stay is leaving.
        usort($moves, function (array $a, array $b): int {
            $aLater = $a[2] > 0;
            $bLater = $b[2] > 0;

            if ($aLater !== $bLater) {
                return $aLater ? -1 : 1;
            }

            return $aLater ? strcmp($b[1], $a[1]) : strcmp($a[1], $b[1]);
        });
        $leaving = array_keys(array_filter($changes, fn (?FacilityStayChange $change): bool => $change?->outcome === FacilityStayChange::CANCEL));
        $pending = [];

        foreach ($chosenMoves as [$booking, $to, $overbook]) {
            $full = $this->availability->refusalFor($booking->facility, $to, $booking->starts_at, $booking->ends_at, $booking->quantity, $booking->id, $pending, $booking->private, $leaving) !== null;
            $changes[$booking->id] = new FacilityStayChange($booking, FacilityStayChange::MOVE, $to, chosen: true, problem: $full && ! $overbook ? FacilityStayChange::PROBLEM_FULL : null);
            $leaving[] = $booking->id;
            $moved = $booking->replicate();
            $moved->booking_date = CarbonImmutable::parse($to);
            $pending[] = $moved;
        }

        foreach ($moves as [$booking, $to]) {
            $full = $this->availability->refusalFor($booking->facility, $to, $booking->starts_at, $booking->ends_at, $booking->quantity, $booking->id, $pending, $booking->private, $leaving) !== null;

            if ($full) {
                $changes[$booking->id] = new FacilityStayChange($booking, FacilityStayChange::KEEP, $to, FacilityStayChange::REASON_FULL);

                continue;
            }

            $changes[$booking->id] = new FacilityStayChange($booking, FacilityStayChange::MOVE, $to);
            $leaving[] = $booking->id;
            $moved = $booking->replicate();
            $moved->booking_date = CarbonImmutable::parse($to);
            $pending[] = $moved;
        }

        return array_values(array_filter(
            array_map(fn (FacilityBooking $booking): ?FacilityStayChange => $changes[$booking->id] ?? null, $bookings->all()),
        ));
    }

    /**
     * The whole reservation's stay: its earliest arrival and latest departure.
     *
     * @param  non-empty-array<int, array{0: string, 1: string}>  $units
     * @return array{0: string, 1: string}
     */
    private function stay(array $units): array
    {
        $arrivals = array_map(fn (array $dates): string => $dates[0], $units);
        $departures = array_map(fn (array $dates): string => $dates[1], $units);

        return [min($arrivals), max($departures)];
    }
}
