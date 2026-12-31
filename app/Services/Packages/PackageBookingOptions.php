<?php

namespace App\Services\Packages;

use App\Data\Packages\PackageBookingLegOptionData;
use App\Data\Packages\PackageBookingOptionData;
use App\Data\Reservations\RatePlanOptionData;
use App\Enums\PricingBasis;
use App\Models\Company;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\RatePlanPackageLeg;
use App\Models\RoomType;
use App\Models\User;
use App\Services\Staff\StaffProperties;
use Illuminate\Database\Eloquent\Collection;

/**
 * The packages that have an itinerary and that the user can book: this lodge's, then those of the other group lodges
 * the user can book a trip at (`TripLodges::canBookAt`) with
 * the companies of this lodge that may use them there (`TripCompanyRates`); one open to none of them is left out. Every partner lodge of the itinerary is one the user has access to. Each stay lists the active room types its
 * plan sells at that lodge.
 * See docs/09-packages/04-cross-property-packages.md#booking.
 */
class PackageBookingOptions
{
    public function __construct(private StaffProperties $staffProperties, private TripLodges $tripLodges, private TripCompanyRates $tripCompanyRates) {}

    /**
     * @return list<PackageBookingOptionData>
     */
    public function forUser(User $user, Property $property): array
    {
        $activeIds = $this->staffProperties->activePropertyIds($user);
        $lodgeIds = $property->property_group_id === null ? [$property->id] : Property::query()
            ->where('property_group_id', $property->property_group_id)
            ->whereIn('id', [$property->id, ...$activeIds])
            ->get()
            ->filter(fn (Property $lodge): bool => $this->tripLodges->canBookAt($user, $property, $lodge))
            ->modelKeys();
        $plans = RatePlan::query()
            ->whereIn('property_id', $lodgeIds)
            ->whereNull('archived_at')
            ->where('pricing_basis', PricingBasis::Package->value)
            ->forStays()
            ->whereHas('packageLegs')
            ->with(['property', 'packageLegs.legProperty', 'packageLegs.partnerRatePlan.roomTypes', 'roomTypes', 'companies:id'])
            ->orderBy('position')->orderBy('id')
            ->get()
            ->sortBy(fn (RatePlan $plan): int => $plan->property_id === $property->id ? 0 : 1);

        $companyIdsByMarket = Company::query()->where('property_id', $property->id)->whereNotNull('market')
            ->get(['id', 'market'])
            ->groupBy(fn (Company $company): string => $company->market->value)
            ->map(fn ($companies): array => array_values($companies->pluck('id')->map(intval(...))->all()))
            ->all();

        $openTo = [];

        foreach ($plans->where('property_id', '<>', $property->id)->groupBy('property_id') as $lodgePlans) {
            $companiesAt = $this->tripCompanyRates->companiesAt($property, $lodgePlans->first()->property);

            foreach ($lodgePlans as $plan) {
                $openTo[$plan->id] = $this->tripCompanyRates->openTo($plan, $companiesAt);
            }
        }

        return array_values($plans
            ->filter(fn (RatePlan $plan): bool => ($openTo[$plan->id] ?? null) !== [])
            ->filter(fn (RatePlan $plan): bool => $plan->packageLegs->every(fn (RatePlanPackageLeg $leg): bool => $leg->partner_rate_plan_id === null || in_array($leg->leg_property_id, $activeIds, true)))
            ->map(fn (RatePlan $plan): PackageBookingOptionData => new PackageBookingOptionData(
                $plan->id,
                $plan->name,
                (int) $plan->fixed_nights,
                array_values($plan->packageLegs->map(fn (RatePlanPackageLeg $leg): PackageBookingLegOptionData => match (true) {
                    $leg->leg_property_id === null => new PackageBookingLegOptionData(null, (string) $leg->third_party_name, false, $leg->default_nights, null, []),
                    $leg->partner_rate_plan_id === null => new PackageBookingLegOptionData($plan->property_id, $plan->property->name, true, $leg->default_nights, $plan->id, $this->roomTypes($plan->roomTypes)),
                    default => new PackageBookingLegOptionData($leg->leg_property_id, $leg->legProperty->name, false, $leg->default_nights, $leg->partner_rate_plan_id, $this->roomTypes($leg->partnerRatePlan->roomTypes)),
                })->all()),
                RatePlanOptionData::fromModel($plan, $plan->property_id === $property->id ? ($companyIdsByMarket[$plan->company_market->value] ?? []) : [])->openToCompanies($openTo[$plan->id] ?? null),
                $plan->property_id,
                $plan->property->code,
                $plan->property->name,
            ))
            ->all());
    }

    /**
     * @param  Collection<int, RoomType>  $roomTypes
     * @return list<array{value: string, label: string}>
     */
    private function roomTypes(Collection $roomTypes): array
    {
        return array_values($roomTypes
            ->whereNull('archived_at')
            ->sortBy('position')
            ->map(fn (RoomType $roomType): array => ['value' => (string) $roomType->id, 'label' => $roomType->name])
            ->all());
    }
}
