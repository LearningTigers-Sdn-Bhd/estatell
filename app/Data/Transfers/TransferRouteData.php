<?php

namespace App\Data\Transfers;

use App\Enums\TransportDirection;
use App\Models\TransportRoute;
use Spatie\LaravelData\Data;

/**
 * One road route in the transfer pickers. The prices are the charge items' fixed amounts, null for "No charge". A null
 * direction is a two-way route, shown in both pickers. Load `perPersonChargeItem` and `privateChargeItem`.
 */
class TransferRouteData extends Data
{
    public function __construct(
        public int $id,
        public ?TransportDirection $direction,
        public string $name,
        public string $place,
        public ?int $minutes,
        public ?int $sharedChargeItemId,
        public ?string $sharedChargeItemName,
        public ?string $sharedAmount,
        public ?int $privateChargeItemId,
        public ?string $privateChargeItemName,
        public ?string $privateAmount,
        public bool $active,
    ) {}

    public static function fromModel(TransportRoute $route): self
    {
        return new self(
            id: $route->id,
            direction: $route->direction,
            name: $route->name,
            place: $route->place,
            minutes: $route->minutes,
            sharedChargeItemId: $route->per_person_charge_item_id,
            sharedChargeItemName: $route->perPersonChargeItem?->name,
            sharedAmount: $route->perPersonChargeItem?->default_amount,
            privateChargeItemId: $route->private_charge_item_id,
            privateChargeItemName: $route->privateChargeItem?->name,
            privateAmount: $route->privateChargeItem?->default_amount,
            active: $route->active,
        );
    }
}
