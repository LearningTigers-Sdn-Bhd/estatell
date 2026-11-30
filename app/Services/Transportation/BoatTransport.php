<?php

namespace App\Services\Transportation;

use App\Actions\Transportation\TransportLegResult;
use App\Data\Transportation\TransportLegData;
use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Models\TransportDeparture;
use App\Models\TransportRoute;
use App\Models\UnitTransportLeg;
use App\Services\Boats\DateSailing;
use App\Services\Boats\DateSailings;
use App\Services\Boats\SailingTimes;

/**
 * Boat legs. A boat sets the unit's expected time: a scheduled boat the departure's property-side time on the trip
 * date (`arrives_at` for Boat in, `leaves_at` for Boat out, or the main sailing's own time), a charter or own boat the
 * time staff typed. A charter takes its route's private price; with no route given it takes the one boat route that
 * serves its direction. See docs/24-transportation/02-boat-trips.md.
 */
class BoatTransport implements TransportStrategy
{
    public function __construct(
        private DateSailings $dateSailings,
        private SailingTimes $sailingTimes,
        private DepartureValues $departureValues,
    ) {}

    public function chargeTypes(): array
    {
        return [TransportChargeType::PerPerson, TransportChargeType::Private, TransportChargeType::Own];
    }

    public function setsUnitTime(): bool
    {
        return true;
    }

    public function runEndsWithLastLeg(): bool
    {
        return false;
    }

    public function plan(Property $property, ReservationUnit $unit, TransportLegData $data, ?UnitTransportLeg $existing): LegPlan|LegRefusal
    {
        if (! in_array($data->chargeType, $this->chargeTypes(), true)) {
            return new LegRefusal(TransportLegResult::REFUSAL_CHARGE_TYPE);
        }

        $scheduled = $data->chargeType === TransportChargeType::PerPerson;
        $tripDate = $unit->{$data->direction->tripDateColumn()};
        $departure = null;
        $route = null;
        $sailing = null;

        if ($scheduled) {
            $departure = TransportDeparture::query()
                ->with('route')
                ->whereKey($data->departureId)
                ->where('property_id', $property->id)
                ->where('direction', $data->direction->value)
                ->where('active', true)
                ->first();

            if ($departure === null) {
                return new LegRefusal(TransportLegResult::REFUSAL_DEPARTURE_NOT_FOUND);
            }

            if ($this->dateSailings->cancelledDepartureIds([$departure->id], $tripDate) !== []) {
                return new LegRefusal(TransportLegResult::REFUSAL_DEPARTURE_CANCELLED, __('The :time boat :direction does not run on :date.', [
                    'time' => substr($departure->leaves_at, 0, 5),
                    'direction' => $data->direction->value,
                    'date' => $tripDate->format('j M'),
                ]));
            }

            if ($data->pickedSailing) {
                $sailing = collect($this->dateSailings->forDate($property, $tripDate, [$departure->id])[$departure->id] ?? [])
                    ->first(fn (DateSailing $candidate): bool => $data->sailingId === null ? $candidate->isMain : $candidate->sailing?->id === $data->sailingId);

                if ($sailing === null) {
                    return new LegRefusal(TransportLegResult::REFUSAL_DEPARTURE_NOT_FOUND);
                }
            }
        } elseif (blank($data->time)) {
            return new LegRefusal(TransportLegResult::REFUSAL_TIME_REQUIRED);
        }

        if ($data->chargeType === TransportChargeType::Private) {
            $route = $this->charterRoute($property, $data->direction, $data->routeId);

            if ($route === null) {
                return new LegRefusal(TransportLegResult::REFUSAL_ROUTE_NOT_FOUND);
            }
        }

        $time = match (true) {
            $sailing !== null => $sailing->propertyTime().':00',
            $departure !== null => $this->sailingTimes->forTrip($departure, $tripDate),
            default => substr((string) $data->time, 0, 5).':00',
        };
        $sailingId = $sailing === null || $sailing->isMain ? null : $sailing->sailing?->id;
        $note = match (true) {
            filled($data->note) => trim((string) $data->note),
            $scheduled => $existing?->note,
            default => null,
        };

        $attributes = [
            'charge_type' => $data->chargeType->value,
            'transport_departure_id' => $departure?->id,
            'transport_route_id' => $route?->id,
            'note' => $note,
            ...($data->pickedSailing ? ['transport_run_id' => $sailingId] : []),
        ];

        $resetsRun = $existing !== null && (
            $existing->charge_type !== $data->chargeType
            || $existing->transport_departure_id !== $departure?->id
            || ($data->pickedSailing && $existing->transport_run_id !== $sailingId)
        );

        return new LegPlan(
            attributes: $attributes,
            unitTime: $time,
            resetsRun: $resetsRun,
            keepsVanRun: false,
            log: [
                'boat_departure_id' => $departure?->id,
                'transport_route_id' => $route?->id,
                'boat_time' => $sailing->leavesAt ?? substr($departure->leaves_at ?? $time, 0, 5),
                'pickup_point' => $departure?->pickup_point,
                'unit_time' => substr($time, 0, 5),
                'note' => $note,
            ],
            summary: __(':direction: :type at :time.', [
                'direction' => $data->direction->label(TransportMode::Boat),
                'type' => $data->chargeType->label(TransportMode::Boat),
                'time' => substr($time, 0, 5),
            ]),
        );
    }

    public function chargeItemId(UnitTransportLeg $leg): ?int
    {
        return match ($leg->charge_type) {
            TransportChargeType::PerPerson => $leg->boatDeparture === null ? null : $this->departureValues->chargeItemId($leg->boatDeparture),
            TransportChargeType::Private => $leg->transportRoute?->private_charge_item_id,
            default => null,
        };
    }

    /**
     * The charter's boat route: the one staff picked, else the one active boat route with an active departure in this
     * direction, else the property's only active boat route. Null when none fits or several do.
     */
    private function charterRoute(Property $property, TransportDirection $direction, ?int $routeId): ?TransportRoute
    {
        $routes = TransportRoute::query()
            ->where('property_id', $property->id)
            ->ofMode(TransportMode::Boat)
            ->where('active', true);

        if ($routeId !== null) {
            return $routes->whereKey($routeId)->first();
        }

        $serving = (clone $routes)
            ->whereHas('departures', fn ($departures) => $departures->where('direction', $direction->value)->where('active', true))
            ->limit(2)
            ->get();

        if ($serving->count() === 1) {
            return $serving->first();
        }

        $all = $routes->limit(2)->get();

        return $serving->isEmpty() && $all->count() === 1 ? $all->first() : null;
    }
}
