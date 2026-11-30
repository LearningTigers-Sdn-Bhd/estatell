<?php

namespace App\Data\Transfers;

use App\Enums\TransportMode;
use App\Models\TransportRoute;
use Spatie\LaravelData\Data;

/**
 * One route in the leg and transfer pickers. Every route is two-way (step 11). The prices are the charge items' fixed
 * amounts, null for "No charge". `shared*` is the per person price. Load `perPersonChargeItem` and `privateChargeItem`.
 */
class TransferRouteData extends Data
{
    public function __construct(
        public int $id,
        public TransportMode $mode,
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
            mode: $route->mode,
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
