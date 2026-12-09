<?php

namespace App\Services\Transportation;

use App\Actions\Transportation\TransportLegResult;
use App\Data\Transportation\TransportLegData;
use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Models\TransportRoute;
use App\Models\UnitTransportLeg;

/**
 * Road legs (land transfers). A van does not set the unit's time. Every road leg has a route and a pick-up time; a leg
 * on a van run moves to the run of its new time with the same van and driver. A van run ends with its last leg.
 * See docs/24-transportation/06-legs.md.
 */
class RoadTransport implements TransportStrategy
{
    public function chargeTypes(): array
    {
        return [TransportChargeType::PerPerson, TransportChargeType::Private, TransportChargeType::Included];
    }

    public function setsUnitTime(): bool
    {
        return false;
    }

    public function runEndsWithLastLeg(): bool
    {
        return true;
    }

    public function plan(Property $property, ReservationUnit $unit, TransportLegData $data, ?UnitTransportLeg $existing): LegPlan|LegRefusal
    {
        if (! in_array($data->chargeType, $this->chargeTypes(), true)) {
            return new LegRefusal(TransportLegResult::REFUSAL_CHARGE_TYPE);
        }

        $route = TransportRoute::query()
            ->whereKey($data->routeId)
            ->where('property_id', $property->id)
            ->ofMode(TransportMode::Road)
            ->where('active', true)
            ->first();

        if ($route === null) {
            return new LegRefusal(TransportLegResult::REFUSAL_ROUTE_NOT_FOUND);
        }

        if (blank($data->time)) {
            return new LegRefusal(TransportLegResult::REFUSAL_TIME_REQUIRED);
        }

        $time = substr((string) $data->time, 0, 5).':00';
        $flightNumber = filled($data->flightNumber) ? mb_strtoupper(trim((string) $data->flightNumber)) : null;

        return new LegPlan(
            attributes: [
                'charge_type' => $data->chargeType->value,
                'transport_route_id' => $route->id,
                'pickup_time' => $time,
                'flight_number' => $flightNumber,
                'note' => filled($data->note) ? trim((string) $data->note) : null,
                'handover_note' => filled($data->handoverNote) ? trim((string) $data->handoverNote) : null,
                'bags' => $data->bags,
            ],
            unitTime: null,
            resetsRun: false,
            keepsVanRun: true,
            log: [
                'transport_route_id' => $route->id,
                'route' => $route->name,
                'pickup_time' => substr($time, 0, 5),
                'flight_number' => $flightNumber,
            ],
            summary: __(':direction: :mode, :route at :time.', [
                'direction' => self::partLabel($data->direction, $data->part),
                'mode' => $data->chargeType->label(TransportMode::Road),
                'route' => $route->name,
                'time' => substr($time, 0, 5),
            ]),
        );
    }

    /**
     * "Transfer in", or "Transfer in, part 2" for a later part. Part 1 keeps the plain words, as a transfer had before
     * it had parts.
     */
    public static function partLabel(TransportDirection $direction, int $part): string
    {
        $label = $direction->label(TransportMode::Road);

        return $part === 1 ? $label : __(':direction, part :part', ['direction' => $label, 'part' => $part]);
    }

    public function chargeItemId(UnitTransportLeg $leg): ?int
    {
        return match ($leg->charge_type) {
            TransportChargeType::PerPerson => $leg->transportRoute?->per_person_charge_item_id,
            TransportChargeType::Private => $leg->transportRoute?->private_charge_item_id,
            default => null,
        };
    }
}
