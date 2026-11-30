<?php

namespace App\Data\Transportation;

use App\Data\Shared\BadgeData;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\TransportRoute;
use Spatie\LaravelData\Data;

/**
 * One route on Settings › Transportation › Routes. The prices are the charge items' fixed amounts, null for "No charge".
 * A null direction is two-way. Load `perPersonChargeItem`, `privateChargeItem`, `defaultVehicle` and count `departures`.
 */
class TransportRouteData extends Data
{
    public function __construct(
        public int $id,
        public TransportMode $mode,
        public string $modeLabel,
        public BadgeData $modeBadge,
        public ?TransportDirection $direction,
        public ?string $directionLabel,
        public string $name,
        public string $place,
        public ?int $minutes,
        public ?int $seats,
        public ?int $perPersonChargeItemId,
        public ?string $perPersonChargeItemName,
        public ?string $perPersonAmount,
        public ?int $privateChargeItemId,
        public ?string $privateChargeItemName,
        public ?string $privateAmount,
        public ?int $defaultVehicleId,
        public ?string $defaultVehicleName,
        public int $departureCount,
        public bool $active,
    ) {}

    public static function fromModel(TransportRoute $route): self
    {
        return new self(
            id: $route->id,
            mode: $route->mode,
            modeLabel: $route->mode->label(),
            modeBadge: BadgeData::fromTransportMode($route->mode),
            direction: $route->direction,
            directionLabel: $route->direction?->label($route->mode),
            name: $route->name,
            place: $route->place,
            minutes: $route->minutes,
            seats: $route->seats,
            perPersonChargeItemId: $route->per_person_charge_item_id,
            perPersonChargeItemName: $route->perPersonChargeItem?->name,
            perPersonAmount: $route->perPersonChargeItem?->default_amount,
            privateChargeItemId: $route->private_charge_item_id,
            privateChargeItemName: $route->privateChargeItem?->name,
            privateAmount: $route->privateChargeItem?->default_amount,
            defaultVehicleId: $route->default_vehicle_id,
            defaultVehicleName: $route->defaultVehicle?->name,
            departureCount: (int) ($route->departures_count ?? 0),
            active: $route->active,
        );
    }
}
