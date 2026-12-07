<?php

namespace App\Data\Rates;

use App\Data\Shared\BadgeData;
use App\Enums\CompanyAccess;
use App\Enums\PackageDropOutPricing;
use App\Enums\PackageUnit;
use App\Enums\PricingBasis;
use App\Enums\RateDerivation;
use App\Enums\RatePlanStatus;
use App\Enums\Tone;
use App\Models\RatePlan;
use Spatie\LaravelData\Data;

/** One row of the rate plans list, and the values of the plan editor. */
class RatePlanData extends Data
{
    /**
     * @param  list<int>  $roomTypeIds  The active room types the plan sells.
     * @param  list<string>  $roomTypeNames  The names of those room types, in display order.
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $description,
        public PricingBasis $pricingBasis,
        public ?int $fixedNights,
        public ?PackageUnit $packageUnit,
        public ?int $extraNightRatePlanId,
        public ?int $extraBedNightRatePlanId,
        public ?int $tourFacilityId,
        public PackageDropOutPricing $dropOutPricing,
        public ?int $dayUseMinHours,
        public ?int $dayUseMaxHours,
        public ?string $dayUseFrom,
        public ?string $dayUseUntil,
        public ?int $minRooms,
        public ?int $maxRooms,
        public ?int $groupRatePlanId,
        public bool $usesChildPrices,
        public string $family,
        public string $pricingLabel,
        public Tone $familyTone,
        public Tone $pricingTone,
        public string $extraAdultAmount,
        public string $extraChildAmount,
        public string $singleSupplement,
        public ?string $singleSupplementPercent,
        public ?string $bedSingleSupplementPercent,
        public bool $childWithOneAdultPaysAdult,
        public bool $archived,
        public BadgeData $status,
        public bool $isDerived,
        public bool $checkChildPrices,
        public bool $bookableOnline,
        public bool $isComplimentary,
        public bool $offerableOnline,
        public array $roomTypeIds,
        public array $roomTypeNames,
    ) {}

    /**
     * Load the plan's `roomTypes` first, and `parent` to show what a derived plan follows. Archived room types are left out.
     */
    public static function fromModel(RatePlan $ratePlan): self
    {
        $roomTypes = $ratePlan->roomTypes->whereNull('archived_at')->sortBy(['position', 'id'])->values();

        return new self(
            id: $ratePlan->id,
            name: $ratePlan->name,
            description: $ratePlan->description,
            pricingBasis: $ratePlan->pricing_basis,
            fixedNights: $ratePlan->fixed_nights,
            packageUnit: $ratePlan->package_unit,
            extraNightRatePlanId: $ratePlan->extra_night_rate_plan_id,
            extraBedNightRatePlanId: $ratePlan->extra_bed_night_rate_plan_id,
            tourFacilityId: $ratePlan->tour_facility_id,
            dropOutPricing: $ratePlan->drop_out_pricing ?? PackageDropOutPricing::KeepPrice,
            dayUseMinHours: $ratePlan->day_use_min_hours,
            dayUseMaxHours: $ratePlan->day_use_max_hours,
            dayUseFrom: $ratePlan->day_use_from === null ? null : substr($ratePlan->day_use_from, 0, 5),
            dayUseUntil: $ratePlan->day_use_until === null ? null : substr($ratePlan->day_use_until, 0, 5),
            minRooms: $ratePlan->min_rooms,
            maxRooms: $ratePlan->max_rooms,
            groupRatePlanId: $ratePlan->group_rate_plan_id,
            usesChildPrices: $ratePlan->pricing_basis->usesChildPrices($ratePlan->package_unit),
            family: $ratePlan->pricing_basis->family(),
            pricingLabel: self::pricingLabel($ratePlan),
            familyTone: $ratePlan->pricing_basis->familyTone(),
            pricingTone: $ratePlan->pricing_basis->tone(),
            extraAdultAmount: $ratePlan->extra_adult_amount,
            extraChildAmount: $ratePlan->extra_child_amount,
            singleSupplement: $ratePlan->single_supplement,
            singleSupplementPercent: $ratePlan->single_supplement_percent,
            bedSingleSupplementPercent: $ratePlan->bed_single_supplement_percent,
            childWithOneAdultPaysAdult: (bool) $ratePlan->child_with_one_adult_pays_adult,
            archived: $ratePlan->archived_at !== null,
            status: BadgeData::fromRatePlanStatus($ratePlan->archived_at === null ? RatePlanStatus::Active : RatePlanStatus::Archived),
            isDerived: $ratePlan->parent_rate_plan_id !== null,
            checkChildPrices: $ratePlan->needs_child_price_review,
            bookableOnline: $ratePlan->bookable_online,
            isComplimentary: $ratePlan->is_complimentary,
            offerableOnline: $ratePlan->archived_at === null && $ratePlan->pricing_basis !== PricingBasis::DayUse && $ratePlan->company_access === CompanyAccess::Everyone,
            roomTypeIds: array_values(array_map(intval(...), $roomTypes->pluck('id')->all())),
            roomTypeNames: array_values(array_map(strval(...), $roomTypes->pluck('name')->all())),
        );
    }

    private static function pricingLabel(RatePlan $ratePlan): string
    {
        if ($ratePlan->parent_rate_plan_id === null || ! $ratePlan->relationLoaded('parent') || $ratePlan->derivation === null) {
            return $ratePlan->pricing_basis->label();
        }

        $value = (float) $ratePlan->derivation_value;
        $change = ($value < 0 ? '-' : '+').rtrim(rtrim(number_format(abs($value), 2, '.', ''), '0'), '.')
            .($ratePlan->derivation === RateDerivation::Percent ? '%' : '');

        return __('Follows :parent :change', ['parent' => $ratePlan->parent->name, 'change' => $change]);
    }
}
