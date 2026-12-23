<?php

namespace App\Data\Rates;

use App\Models\DynamicRateTier;
use Spatie\LaravelData\Data;

/** One occupancy tier. `percent` is signed: a negative value lowers the price. */
class DynamicRateTierData extends Data
{
    public function __construct(
        public int $occupancyFrom,
        public string $percent,
    ) {}

    public static function fromModel(DynamicRateTier $tier): self
    {
        return new self($tier->occupancy_from, $tier->percent);
    }
}
