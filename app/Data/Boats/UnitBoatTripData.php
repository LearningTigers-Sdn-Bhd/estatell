<?php

namespace App\Data\Boats;

use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Models\ReservationUnit;
use App\Models\UnitTransportLeg;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;

/**
 * One direction of a unit's boat trip as the Boat row shows it. `summary` is the readable line: "Scheduled boat · 09:00
 * Kuala Besut → 09:45", or "Own boat · 11:30 · Guest's own speedboat". A trip on a departure that is no longer available
 * says "unavailable" and keeps its departure, so staff see it and pick another. `time` is the unit's time, read for a
 * charter or own boat trip only. `routeId` is a charter's boat route. `short` is the inline text of the Units tab: a scheduled boat by the time it leaves
 * ("06:00 boat", so Boat in does not repeat the arrival time of Stay), a charter or own boat by the unit's time
 * ("Charter 10:30", "Own 11:30"), with `summary` in its tooltip.
 */
class UnitBoatTripData extends Data
{
    public function __construct(
        public TransportDirection $direction,
        public TransportChargeType $mode,
        public string $modeLabel,
        public ?int $boatDepartureId,
        public ?int $routeId,
        public bool $departureAvailable,
        public ?string $time,
        public ?string $note,
        public string $summary,
        public string $short,
    ) {}

    /**
     * The trip of one direction, or null when the unit has none. Expects `boatDeparture` to be loaded on the trip.
     *
     * @param  Collection<int, UnitTransportLeg>  $trips
     */
    public static function forDirection(Collection $trips, TransportDirection $direction, ReservationUnit $unit): ?self
    {
        $trip = $trips->first(fn (UnitTransportLeg $trip): bool => $trip->direction === $direction);

        if ($trip === null) {
            return null;
        }

        $departure = $trip->boatDeparture;
        $available = $departure !== null && $departure->active;
        $time = $trip->charge_type === TransportChargeType::PerPerson ? null : substr($direction === TransportDirection::In ? $unit->arrival_time : $unit->departure_time, 0, 5);

        $parts = [$trip->charge_type->label($trip->mode)];

        if ($departure !== null) {
            $parts[] = substr($departure->leaves_at, 0, 5).($departure->pickup_point !== null ? ' '.$departure->pickup_point : '').' → '.substr($departure->arrives_at, 0, 5);
        } elseif ($time !== null) {
            $parts[] = $time;
        }

        if ($trip->note !== null) {
            $parts[] = $trip->note;
        }

        if (! $available && $departure !== null) {
            $parts[] = __('unavailable');
        }

        return new self(
            direction: $direction,
            mode: $trip->charge_type,
            modeLabel: $trip->charge_type->label($trip->mode),
            boatDepartureId: $trip->transport_departure_id,
            routeId: $trip->transport_route_id,
            departureAvailable: $available,
            time: $time,
            note: $trip->note,
            summary: implode(' · ', $parts),
            short: match (true) {
                $departure !== null => __(':time boat', ['time' => substr($departure->leaves_at, 0, 5)]),
                $trip->charge_type === TransportChargeType::Private => __('Charter :time', ['time' => $time]),
                default => __('Own :time', ['time' => $time]),
            },
        );
    }
}
