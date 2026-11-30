<?php

namespace App\Actions\Boats;

use App\Actions\Transportation\SetTransportLeg;
use App\Actions\Transportation\TransportLegRefused;
use App\Data\Reservations\ReservationUnitOptionData;
use App\Data\Transportation\TransportLegData;
use App\Enums\RunKind;
use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Models\TransportDeparture;
use App\Models\TransportRun;
use App\Models\UnitTransportLeg;
use App\Models\User;
use App\Services\Boats\BoatTripUsage;
use App\Services\Boats\DateSailing;
use App\Services\Boats\DateSailings;
use App\Services\Reservations\ReservationRoomBox;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class MoveBoatTrips
{
    public function __construct(
        private SetTransportLeg $setLeg,
        private DateSailings $dateSailings,
        private BoatTripUsage $boatTripUsage,
        private ReservationRoomBox $roomBox,
    ) {}

    /**
     * Move trips to another sailing of the same date and direction, as one change. The target is a stored sailing
     * (`$sailingId`), or the main sailing of a departure (`$departureId`, for a date that has no rows yet).
     *
     * - Another boat of the same departure: `transport_run_id` is set (null for the main sailing). The booked departure and
     *   the fare stay.
     * - Another departure: `SetTransportLeg` runs with that departure, so the fare changes as for any departure change.
     * - The unit time follows the target sailing, and the tick clears, because the guests are now on another boat.
     *
     * Lock order is the departures (by id), then the units (by id), as `SetTransportLegs`. All or nothing: the first refusal
     * rolls everything back and names the room. Logs `reservation.boat_trip_moved` on each reservation. See
     * docs/24-transportation/04-sailings.md#move-guests.
     *
     * @param  list<int>  $tripIds
     */
    public function __invoke(User $actor, Property $property, array $tripIds, ?int $sailingId = null, ?int $departureId = null): SailingResult
    {
        $ids = collect($tripIds)->map(intval(...))->unique()->sort()->values();
        $trips = UnitTransportLeg::query()->ofMode(TransportMode::Boat)->where('property_id', $property->id)->whereKey($ids->all())->with('reservationUnit')->orderBy('id')->get();

        if ($ids->isEmpty() || $trips->count() !== $ids->count()) {
            return SailingResult::refused(SailingResult::REFUSAL_SAILING_NOT_FOUND);
        }

        $targetSailing = null;

        if ($sailingId !== null) {
            $targetSailing = TransportRun::query()
                ->ofMode(TransportMode::Boat)
                ->where('property_id', $property->id)
                ->where('kind', RunKind::Guests->value)
                ->whereNull('cancelled_at')
                ->find($sailingId);
            $departureId = $targetSailing?->transport_departure_id;
        }

        $toExtra = $targetSailing !== null && $targetSailing->transport_departure_id === null;
        $departure = $departureId === null ? null : TransportDeparture::query()->where('property_id', $property->id)->find($departureId);

        if ($departure === null && ! $toExtra) {
            return SailingResult::refused(SailingResult::REFUSAL_SAILING_NOT_FOUND);
        }

        $direction = $toExtra ? $targetSailing->direction : $departure->direction;

        $dates = $trips->map(fn (UnitTransportLeg $trip): string => $trip->reservationUnit->{$trip->direction->tripDateColumn()}->toDateString())->unique();
        $date = $targetSailing->date ?? CarbonImmutable::parse((string) $dates->first());

        if ($dates->count() !== 1 || $dates->first() !== $date->toDateString()
            || $trips->contains(fn (UnitTransportLeg $trip): bool => $trip->direction !== $direction)
            || ($toExtra && $trips->contains(fn (UnitTransportLeg $trip): bool => $trip->transport_departure_id === null))) {
            return SailingResult::refused(SailingResult::REFUSAL_TARGET_MISMATCH);
        }

        if ($date->toDateString() < $this->boatTripUsage->businessDate($property)->toDateString()) {
            return SailingResult::refused(SailingResult::REFUSAL_DATE_CLOSED);
        }

        $failedUnit = null;

        try {
            return DB::transaction(function () use ($actor, $property, $trips, $departure, $direction, $date, $targetSailing, $toExtra, &$failedUnit): SailingResult {
                $departureIds = array_values($trips->pluck('transport_departure_id')->push($departure?->id)->filter()->map(intval(...))->unique()->sort()->all());
                TransportDeparture::query()->where('property_id', $property->id)->whereKey($departureIds)->orderBy('id')->lockForUpdate()->get();
                TransportRun::query()->where('property_id', $property->id)->whereIn('transport_departure_id', $departureIds)->whereDate('date', $date->toDateString())->orderBy('id')->lockForUpdate()->get();
                $units = ReservationUnit::query()->with('reservation')->whereKey($trips->pluck('reservation_unit_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

                if ($toExtra) {
                    TransportRun::query()->where('property_id', $property->id)->whereKey($targetSailing->id)->lockForUpdate()->get();
                }

                $views = $this->dateSailings->forDate($property, $date, $departureIds, true);
                $extras = $this->dateSailings->extras($property, $date);
                $target = $toExtra
                    ? collect($extras)->first(fn (DateSailing $sailing): bool => $sailing->sailing?->id === $targetSailing->id)
                    : collect($views[$departure->id])->first(fn (DateSailing $sailing): bool => $targetSailing === null ? $sailing->isMain : $sailing->sailing?->id === $targetSailing->id);

                if ($target === null) {
                    return SailingResult::refused(SailingResult::REFUSAL_SAILING_NOT_FOUND);
                }

                $timeColumn = $direction === TransportDirection::In ? 'arrival_time' : 'departure_time';
                $postedFareKept = false;

                foreach ($trips as $listed) {
                    $trip = UnitTransportLeg::query()->ofMode(TransportMode::Boat)->lockForUpdate()->findOrFail($listed->id);
                    $unit = $units[$trip->reservation_unit_id];
                    $from = $this->dateSailings->sailingOf($trip, $views, $extras);

                    if (($toExtra || $trip->transport_departure_id === $departure->id) && $from?->key() === $target->key()) {
                        continue;
                    }

                    if ($toExtra) {
                        $trip->forceFill(['transport_run_id' => $target->sailing->id, 'ticked_at' => null, 'ticked_by' => null])->save();
                    } elseif ($trip->transport_departure_id === $departure->id) {
                        $trip->forceFill(['transport_run_id' => $target->isMain ? null : $target->sailing->id, 'ticked_at' => null, 'ticked_by' => null])->save();
                    } else {
                        $set = ($this->setLeg)($actor, $unit, new TransportLegData(
                            mode: TransportMode::Boat,
                            direction: $trip->direction,
                            chargeType: TransportChargeType::PerPerson,
                            departureId: $departure->id,
                            note: $trip->note,
                        ));

                        if ($set->isRefused()) {
                            $failedUnit = $unit;

                            throw new TransportLegRefused((string) $set->refusal);
                        }

                        $postedFareKept = $postedFareKept || $set->postedChargeKept;
                        $trip->refresh()->forceFill(['transport_run_id' => $target->isMain ? null : $target->sailing->id])->save();
                    }

                    if (substr((string) $unit->refresh()->{$timeColumn}, 0, 5) !== $target->propertyTime()) {
                        $unit->forceFill([$timeColumn => $target->propertyTime().':00'])->save();
                    }

                    activity()
                        ->performedOn($unit->reservation)
                        ->causedBy($actor)
                        ->event('reservation.boat_trip_moved')
                        ->withProperties([
                            'property_id' => $property->id,
                            'reservation_unit_id' => $unit->id,
                            'direction' => $trip->direction->value,
                            'from_boat_departure_id' => $listed->transport_departure_id,
                            'to_boat_departure_id' => $departure?->id,
                            'from_boat_sailing_id' => $from?->sailing?->id,
                            'to_boat_sailing_id' => $target->sailing?->id,
                            'boat' => $target->boat?->name,
                            'boat_time' => $target->leavesAt,
                            'unit_time' => $target->propertyTime(),
                        ])
                        ->log('Boat trip moved');
                }

                return SailingResult::done($target->sailing, $postedFareKept);
            });
        } catch (TransportLegRefused $refused) {
            return SailingResult::refused($refused->refusal, unitLabel: $failedUnit === null ? null : $this->label($failedUnit));
        }
    }

    /** "Double · 104", the label of the unit on the reservation page. Read only when a refusal names it. */
    private function label(ReservationUnit $unit): string
    {
        $unit->loadMissing('roomType');
        $assigned = $this->roomBox->assignmentsForUnits([$unit->id])[$unit->id] ?? null;

        return ReservationUnitOptionData::fromModel($unit, $assigned)->label;
    }
}
