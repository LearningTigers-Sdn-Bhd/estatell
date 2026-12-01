<?php

namespace App\Data\Boats;

use App\Enums\ChargingUnit;
use App\Models\ChargeItem;
use Spatie\LaravelData\Data;

/** A Transport charge item offered as a departure's fare. `isFare` is false for one charged other than per guest, which a departure keeps until staff change it. */
class BoatFareData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $amount,
        public bool $active,
        public bool $isFare,
    ) {}

    public static function fromModel(ChargeItem $chargeItem): self
    {
        return new self(
            id: $chargeItem->id,
            name: $chargeItem->name,
            amount: $chargeItem->default_amount,
            active: $chargeItem->active,
            isFare: $chargeItem->charging_unit === ChargingUnit::PerGuest,
        );
    }
}
