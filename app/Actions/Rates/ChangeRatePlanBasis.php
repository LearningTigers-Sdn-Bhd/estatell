<?php

namespace App\Actions\Rates;

use App\Enums\AgeBandPricing;
use App\Enums\PackageUnit;
use App\Enums\PricingBasis;
use App\Enums\StayDiscountType;
use App\Events\RatesChanged;
use App\Models\Property;
use App\Models\Rate;
use App\Models\RateOccupancyPrice;
use App\Models\RatePlan;
use App\Models\RoomType;
use App\Models\TimelineSetting;
use App\Models\User;
use App\Services\Rates\PricingBasisLock;
use Illuminate\Support\Facades\DB;

class ChangeRatePlanBasis
{
    public function __construct(private PricingBasisLock $lock) {}

    /**
     * Switch a plan that nothing uses yet between Per room, Per guest and Package, or change what a package is charged on.
     *
     * The plan's prices are cleared, because an amount means something else on the other basis. Selling restrictions stay.
     * A plan charged per guest gets the starter child prices (youngest group free, every other group 50%), any other plan
     * has none. Entering or leaving Package also clears the long-stay discounts, the activities, the itinerary, the arrival
     * weekdays, the price parts and the package rules. Price parts stay when only the package's unit changes, without their amounts. Between Per room and Per guest the discounts stay, and an amount is taken once per room,
     * as it was on the Per room plan. A new package cannot be the Timeline's default plan, so it is removed there.
     *
     * Returns false, writing nothing, when `PricingBasisLock` refuses the plan or a room type it sells, when the new basis is
     * not one of the three, or when a new package has no unit or not 1 to 30 nights. Choosing the current basis and unit
     * changes nothing and returns true. A plan that is already a package keeps its nights.
     */
    public function __invoke(User $actor, RatePlan $ratePlan, PricingBasis $basis, ?PackageUnit $packageUnit = null, ?int $fixedNights = null): bool
    {
        return DB::transaction(function () use ($actor, $ratePlan, $basis, $packageUnit, $fixedNights): bool {
            $property = Property::query()->lockForUpdate()->findOrFail($ratePlan->property_id);
            $ratePlan = RatePlan::query()->lockForUpdate()->findOrFail($ratePlan->id);

            $from = $ratePlan->pricing_basis;
            $fromUnit = $ratePlan->package_unit;
            $isPackage = $basis === PricingBasis::Package;
            $packageUnit = $isPackage ? $packageUnit : null;
            $fixedNights = $isPackage ? ($ratePlan->fixed_nights ?? $fixedNights) : null;

            if (
                ! in_array($basis, PricingBasisLock::CHANGEABLE, true)
                || ($isPackage && ($packageUnit === null || $fixedNights === null || $fixedNights < 1 || $fixedNights > 30))
                || $this->lock->message($ratePlan) !== null
                || $this->lock->roomTypeMessage($ratePlan, $basis) !== null
            ) {
                return false;
            }

            if ($from === $basis && $fromUnit === $packageUnit) {
                return true;
            }

            $this->clearPrices($ratePlan);

            if ($from !== $basis && ($isPackage || $from === PricingBasis::Package)) {
                $this->clearPackageSetup($ratePlan);
            }

            $ratePlan->parts()->update(['single_supplement_amount' => '0.00']);
            $ratePlan->stayDiscounts()->where('discount_type', StayDiscountType::Amount)->update(['per_room' => $basis === PricingBasis::PerGuest]);

            if ($isPackage) {
                TimelineSetting::query()->where('property_id', $property->id)->where('default_rate_plan_id', $ratePlan->id)->update(['default_rate_plan_id' => null]);
            }

            $ratePlan->forceFill([
                'pricing_basis' => $basis,
                'package_unit' => $packageUnit,
                'fixed_nights' => $fixedNights,
                'needs_child_price_review' => false,
                ...($isPackage || $from === PricingBasis::Package ? [
                    'extra_adult_amount' => '0.00',
                    'extra_child_amount' => '0.00',
                    'single_supplement' => '0.00',
                    'single_supplement_percent' => null,
                    'bed_single_supplement_percent' => null,
                    'child_with_one_adult_pays_adult' => false,
                ] : []),
            ])->save();

            $this->unlinkArchivedMisfits($ratePlan, $basis);
            $this->startChildPrices($property, $ratePlan);

            activity()
                ->performedOn($ratePlan)
                ->causedBy($actor)
                ->event('rate_plan.basis_changed')
                ->withProperties([
                    'property_id' => $property->id,
                    'from' => $from->value,
                    'to' => $basis->value,
                    ...($fromUnit === null ? [] : ['from_unit' => $fromUnit->value]),
                    ...($packageUnit === null ? [] : ['to_unit' => $packageUnit->value]),
                ])
                ->log('Rate plan basis changed');

            event(RatesChanged::forPlan($ratePlan));

            return true;
        });
    }

    /**
     * Remove every price. A day with a selling restriction keeps its row, without a price.
     */
    private function clearPrices(RatePlan $ratePlan): void
    {
        $ratePlan->rates()
            ->whereNull('min_stay')->whereNull('max_stay')
            ->where('closed_to_arrival', false)->where('closed_to_departure', false)->where('stop_sell', false)
            ->delete();

        RateOccupancyPrice::query()->whereIn('rate_id', Rate::query()->where('rate_plan_id', $ratePlan->id)->select('id'))->delete();
        $ratePlan->rates()->whereNotNull('amount')->update(['amount' => null]);
        $ratePlan->packagePrices()->delete();
    }

    /**
     * Remove what only one side of the change can have: long-stay discounts on a nightly plan, the rest on a package.
     */
    private function clearPackageSetup(RatePlan $ratePlan): void
    {
        $ratePlan->stayDiscounts()->delete();
        $ratePlan->activities()->delete();
        $ratePlan->packageLegs()->delete();
        $ratePlan->arrivalWeekdays()->delete();
        $ratePlan->parts()->delete();
        $ratePlan->forceFill(['split_policy_fees' => false, 'extra_night_rate_plan_id' => null, 'extra_bed_night_rate_plan_id' => null, 'drop_out_pricing' => null]);
    }

    /**
     * An archived room type the new basis cannot sell would come back on the plan when it is restored.
     */
    private function unlinkArchivedMisfits(RatePlan $ratePlan, PricingBasis $basis): void
    {
        $ratePlan->roomTypes()->detach($ratePlan->roomTypes()->get()
            ->reject(fn (RoomType $roomType): bool => $basis->fits($roomType->sell_unit))
            ->modelKeys());
    }

    private function startChildPrices(Property $property, RatePlan $ratePlan): void
    {
        $ratePlan->childPrices()->delete();

        if (! $ratePlan->pricing_basis->usesChildPrices($ratePlan->package_unit)) {
            return;
        }

        foreach ($property->ageGroups()->ordered()->get() as $index => $ageGroup) {
            $ratePlan->childPrices()->create($index === 0
                ? ['property_age_group_id' => $ageGroup->id, 'pricing' => AgeBandPricing::Free, 'value' => null]
                : ['property_age_group_id' => $ageGroup->id, 'pricing' => AgeBandPricing::Percent, 'value' => '50.00']);
        }
    }
}
