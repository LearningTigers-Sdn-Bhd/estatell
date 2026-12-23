<?php

namespace App\Data\Rates;

use App\Models\MarketDate;
use Spatie\LaravelData\Data;

/** A holiday or event that dynamic rates can count for. Both days are included. */
class DynamicRateDateData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $startsOn,
        public string $endsOn,
    ) {}

    public static function fromModel(MarketDate $date): self
    {
        return new self($date->id, $date->name, $date->starts_on->toDateString(), $date->ends_on->toDateString());
    }
}
