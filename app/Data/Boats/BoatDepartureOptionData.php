<?php

namespace App\Data\Boats;

use App\Models\TransportDeparture;
use Spatie\LaravelData\Data;

/**
 * An available departure to pick for a Boat in or Boat out trip on the booking form. `propertyTime` is the time the
 * unit takes when the trip is picked (`HH:MM`): the arrival at the property for Boat in, the departure for Boat out.
 * `seats` is the departure's seats, else its route's; null when there is no seat limit.
 */
class BoatDepartureOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $direction,
        public string $leavesAt,
        public string $propertyTime,
        public ?string $pickupPoint,
        public ?int $seats,
    ) {}

    public static function fromModel(TransportDeparture $departure, ?int $seats): self
    {
        return new self(
            id: $departure->id,
            direction: $departure->direction->value,
            leavesAt: substr($departure->leaves_at, 0, 5),
            propertyTime: substr($departure->direction->propertyTime($departure), 0, 5),
            pickupPoint: $departure->pickup_point,
            seats: $seats,
        );
    }
}
