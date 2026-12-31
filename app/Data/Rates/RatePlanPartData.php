<?php

namespace App\Data\Rates;

use App\Models\RatePlanPart;
use Spatie\LaravelData\Data;

/** One part of a package's price, charged on its own item. */
class RatePlanPartData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public int $chargeItemId,
        /** What the part takes of the flat single supplement. */
        public string $singleSupplementAmount,
    ) {}

    public static function fromModel(RatePlanPart $part): self
    {
        return new self($part->id, $part->name, $part->charge_item_id, $part->single_supplement_amount);
    }
}
