<?php

namespace App\Data\Rates;

use App\Enums\PackageUnit;
use App\Enums\PricingBasis;
use App\Models\RatePlan;
use App\Services\Rates\PricingBasisLock;
use Spatie\LaravelData\Data;

/** The Pricing row of the Details tab and its Change dialog. */
class RatePlanPricingTypeData extends Data
{
    /**
     * @param  string|null  $lockedReason  Why the pricing type cannot change, or null when it can.
     * @param  list<array{value: string, label: string, refusal: string|null}>  $options  The types to pick, with why the plan cannot take one now.
     * @param  list<array{value: string, label: string}>  $packageUnits  What a package can be charged on.
     */
    public function __construct(
        public string $label,
        public ?string $lockedReason,
        public array $options,
        public array $packageUnits,
    ) {}

    public static function forPlan(RatePlan $ratePlan, PricingBasisLock $lock): self
    {
        $lockedReason = $lock->message($ratePlan);

        return new self(
            label: $ratePlan->package_unit === null
                ? $ratePlan->pricing_basis->label()
                : __(':type, charged :unit', ['type' => $ratePlan->pricing_basis->label(), 'unit' => mb_strtolower($ratePlan->package_unit->label())]),
            lockedReason: $lockedReason,
            options: $lockedReason !== null ? [] : array_map(fn (PricingBasis $basis): array => [
                'value' => $basis->value,
                'label' => $basis->label(),
                'refusal' => $lock->roomTypeMessage($ratePlan, $basis),
            ], PricingBasisLock::CHANGEABLE),
            packageUnits: PackageUnit::options(),
        );
    }
}
