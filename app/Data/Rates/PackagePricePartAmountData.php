<?php

namespace App\Data\Rates;

use App\Models\PackagePricePartAmount;
use Spatie\LaravelData\Data;

/** What a part takes of one price row: of its price, or of a child's price when an age group is set. */
class PackagePricePartAmountData extends Data
{
    public function __construct(
        public int $partId,
        public ?int $ageGroupId,
        public string $amount,
    ) {}

    public static function fromModel(PackagePricePartAmount $amount): self
    {
        return new self($amount->rate_plan_part_id, $amount->property_age_group_id, $amount->amount);
    }
}
