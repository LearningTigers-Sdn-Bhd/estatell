<?php

namespace App\Data\Rates;

use App\Models\PackagePrice;
use App\Models\PackagePriceChildAmount;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

/** One row of a package plan's price grid: the stay price for a room type, arrival period, pax range and room minimum, with its own child amounts. */
class PackagePriceData extends Data
{
    public function __construct(
        public int $id,
        public ?int $roomTypeId,
        public string $arrivalFrom,
        public string $arrivalTo,
        public ?int $minPax,
        public ?int $maxPax,
        /** Fewest paying guests in one room for this price; null is no minimum. */
        public ?int $minGuests,
        public string $amount,
        /** @var array<int, string> Stay amount by age group id; a group left out uses the plan's child price. */
        #[LiteralTypeScriptType('Record<number, string>')]
        public array $childAmounts,
        /** @var list<PackagePricePartAmountData> */
        public array $partAmounts = [],
    ) {}

    public static function fromModel(PackagePrice $price): self
    {
        return new self(
            id: $price->id,
            roomTypeId: $price->room_type_id,
            arrivalFrom: $price->arrival_from->toDateString(),
            arrivalTo: $price->arrival_to->toDateString(),
            minPax: $price->min_pax,
            maxPax: $price->max_pax,
            minGuests: $price->min_guests,
            amount: $price->amount,
            childAmounts: $price->childAmounts->mapWithKeys(fn (PackagePriceChildAmount $child): array => [$child->property_age_group_id => $child->amount])->all(),
            partAmounts: array_values($price->partAmounts->map(PackagePricePartAmountData::fromModel(...))->all()),
        );
    }
}
