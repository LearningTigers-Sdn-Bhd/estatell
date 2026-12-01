<?php

namespace App\Services\Transportation;

use App\Actions\Transportation\SetTransportLegs;
use App\Data\Transportation\TransportLegData;
use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\UnitTransportLeg;

/**
 * The legs that Add unit copies from the reservation's first unit, boat and road, in travel order. Reads only. A
 * scheduled boat whose departure is no longer available, or a road leg whose route is turned off, is skipped and named
 * for the toast. The legs of a mode the property does not use are skipped silently. Add unit is never refused for a
 * leg. Replaced `CopyableBoatTrips` in step 12b. See docs/24-transportation/07-transportation.md#booking-form.
 */
class CopyableLegs
{
    /**
     * @return array{legs: list<TransportLegData>, skipped: list<string>} The legs to copy, and the skipped legs as
     *                                                                    `Boat in 09:00` or `Transfer in`.
     */
    public function forNewUnit(Reservation $reservation, Property $property): array
    {
        $result = ['legs' => [], 'skipped' => []];
        $first = $reservation->units()->oldest('id')->first(['id', 'arrival_time', 'departure_time']);

        if ($first === null) {
            return $result;
        }

        $legs = UnitTransportLeg::query()
            ->where('reservation_unit_id', $first->id)
            ->with(['boatDeparture', 'transportRoute'])
            ->get()
            ->keyBy(fn (UnitTransportLeg $leg): string => $leg->mode->value.'.'.$leg->direction->value);

        foreach (SetTransportLegs::travelOrder() as [$mode, $direction]) {
            $leg = $legs->get($mode->value.'.'.$direction->value);

            if ($leg === null || ! Transportation::allows($property, $mode)) {
                continue;
            }

            $copy = $mode === TransportMode::Boat ? $this->boat($leg, $first) : $this->road($leg);

            if (is_string($copy)) {
                $result['skipped'][] = $copy;
            } else {
                $result['legs'][] = $copy;
            }
        }

        return $result;
    }

    /**
     * A charter or own boat takes the first unit's time; a scheduled boat its departure, unless that is gone.
     */
    private function boat(UnitTransportLeg $leg, ReservationUnit $first): TransportLegData|string
    {
        if ($leg->charge_type !== TransportChargeType::PerPerson) {
            $time = substr($leg->direction === TransportDirection::In ? (string) $first->arrival_time : (string) $first->departure_time, 0, 5);

            return new TransportLegData(TransportMode::Boat, $leg->direction, $leg->charge_type, routeId: $leg->transport_route_id, time: $time, note: $leg->note);
        }

        $departure = $leg->boatDeparture;

        if ($departure === null || ! $departure->active) {
            return $departure === null
                ? $leg->direction->label(TransportMode::Boat)
                : $leg->direction->label(TransportMode::Boat).' '.substr($departure->leaves_at, 0, 5);
        }

        return new TransportLegData(TransportMode::Boat, $leg->direction, $leg->charge_type, departureId: $departure->id, note: $leg->note);
    }

    /**
     * A road leg keeps its route, charge type, pick-up time, flight, bags and note, unless its route is turned off.
     */
    private function road(UnitTransportLeg $leg): TransportLegData|string
    {
        if ($leg->transportRoute === null || ! $leg->transportRoute->active) {
            return $leg->direction->label(TransportMode::Road);
        }

        return new TransportLegData(
            TransportMode::Road,
            $leg->direction,
            $leg->charge_type,
            routeId: $leg->transport_route_id,
            time: $leg->pickup_time === null ? null : substr((string) $leg->pickup_time, 0, 5),
            flightNumber: $leg->flight_number,
            bags: $leg->bags,
            note: $leg->note,
        );
    }
}
