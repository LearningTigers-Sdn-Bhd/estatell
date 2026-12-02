<?php

namespace App\Data\Rates;

use App\Enums\PackageUnit;
use App\Enums\PricingBasis;
use App\Enums\RateDerivation;
use App\Models\RatePlan;
use Spatie\LaravelData\Data;

/** One plan row under a room type in the rate calendar. Only dates with a price or a restriction have a cell. */
class RateCalendarPlanData extends Data
{
    /**
     * @param  int|null  $followsId  The parent plan when this plan is derived.
     * @param  string|null  $followsName  The parent plan name when this plan is derived.
     * @param  string|null  $derivationValue  Signed: a negative value lowers the parent's price.
     * @param  list<RateCalendarInclusionData>  $inclusions  What the plan includes, in the order of the Inclusions tab.
     * @param  list<RateCalendarCellData>  $cells
     */
    public function __construct(
        public int $id,
        public string $name,
        public PricingBasis $pricingBasis,
        public bool $derived,
        public ?int $followsId,
        public ?string $followsName,
        public ?RateDerivation $derivation,
        public ?string $derivationValue,
        public ?int $fixedNights,
        public ?PackageUnit $packageUnit,
        public array $inclusions,
        public array $cells,
    ) {}

    /**
     * Load the plan's `parent` first when it is derived, and its `inclusions.chargeItem`.
     *
     * @param  list<RateCalendarCellData>  $cells
     */
    public static function fromModel(RatePlan $ratePlan, array $cells): self
    {
        return new self(
            id: $ratePlan->id,
            name: $ratePlan->name,
            pricingBasis: $ratePlan->pricing_basis,
            derived: $ratePlan->parent_rate_plan_id !== null,
            followsId: $ratePlan->parent_rate_plan_id,
            followsName: $ratePlan->parent?->name,
            derivation: $ratePlan->derivation,
            derivationValue: $ratePlan->derivation_value,
            fixedNights: $ratePlan->fixed_nights,
            packageUnit: $ratePlan->package_unit,
            inclusions: array_values($ratePlan->inclusions->map(RateCalendarInclusionData::fromModel(...))->all()),
            cells: $cells,
        );
    }
}
