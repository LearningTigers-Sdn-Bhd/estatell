<?php

namespace App\Data\Transportation;

use App\Data\Shared\BadgeData;
use App\Enums\ChargingUnit;
use App\Enums\TransportMode;
use App\Models\TransportRoute;
use App\Services\Transportation\TransportFares;
use Spatie\LaravelData\Data;

/**
 * One route on Settings › Transportation › Routes. The prices are the charge items' fixed amounts, null for "No charge".
 * A price that is not a fare of its unit carries the warning to show (`TransportFares::notFareReason()`).
 * Load `perPersonChargeItem.transactionCode`, `privateChargeItem.transactionCode`, `defaultVehicle` and count `departures`.
 * The Routes tab also passes the departures that are on and the open bookings with a trip on it; either one turns Delete off.
 */
class TransportRouteData extends Data
{
    public function __construct(
        public int $id,
        public TransportMode $mode,
        public string $modeLabel,
        public BadgeData $modeBadge,
        public string $name,
        public string $place,
        public ?int $minutes,
        public ?int $seats,
        public ?int $perPersonChargeItemId,
        public ?string $perPersonChargeItemName,
        public ?string $perPersonAmount,
        public ?string $perPersonNotFare,
        public ?int $privateChargeItemId,
        public ?string $privateChargeItemName,
        public ?string $privateAmount,
        public ?string $privateNotFare,
        public ?int $defaultVehicleId,
        public ?string $defaultVehicleName,
        public int $departureCount,
        public bool $active,
        public int $activeDepartures,
        public int $openBookings,
    ) {}

    public static function fromModel(TransportRoute $route, int $activeDepartures = 0, int $openBookings = 0): self
    {
        $fares = app(TransportFares::class);

        return new self(
            id: $route->id,
            mode: $route->mode,
            modeLabel: $route->mode->label(),
            modeBadge: BadgeData::fromTransportMode($route->mode),
            name: $route->name,
            place: $route->place,
            minutes: $route->minutes,
            seats: $route->seats,
            perPersonChargeItemId: $route->per_person_charge_item_id,
            perPersonChargeItemName: $route->perPersonChargeItem?->name,
            perPersonAmount: $route->perPersonChargeItem?->default_amount,
            perPersonNotFare: $route->perPersonChargeItem === null ? null : $fares->notFareReason($route->perPersonChargeItem, ChargingUnit::PerGuest),
            privateChargeItemId: $route->private_charge_item_id,
            privateChargeItemName: $route->privateChargeItem?->name,
            privateAmount: $route->privateChargeItem?->default_amount,
            privateNotFare: $route->privateChargeItem === null ? null : $fares->notFareReason($route->privateChargeItem, ChargingUnit::PerItem),
            defaultVehicleId: $route->default_vehicle_id,
            defaultVehicleName: $route->defaultVehicle?->name,
            departureCount: (int) ($route->departures_count ?? 0),
            active: $route->active,
            activeDepartures: $activeDepartures,
            openBookings: $openBookings,
        );
    }
}
