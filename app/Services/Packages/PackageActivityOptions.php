<?php

namespace App\Services\Packages;

use App\Data\Reservations\PackageActivityOptionData;
use App\Enums\PricingBasis;
use App\Features\Facilities;
use App\Models\Property;
use App\Models\RatePlanActivity;
use Laravel\Pennant\Feature;

/**
 * The activities the property's active packages suggest, for the booking form. Inactive facilities are left out.
 * Empty while the Facilities feature is off. See docs/09-packages/03-package-activities.md#booking-form.
 */
class PackageActivityOptions
{
    /**
     * @return list<PackageActivityOptionData>
     */
    public function forProperty(Property $property): array
    {
        if (! Feature::for($property)->active(Facilities::class)) {
            return [];
        }

        return array_values(RatePlanActivity::query()
            ->where('property_id', $property->id)
            ->whereHas('ratePlan', fn ($plans) => $plans->whereNull('archived_at')->where('pricing_basis', PricingBasis::Package->value))
            ->whereHas('facility', fn ($facilities) => $facilities->where('active', true))
            ->with('facility.sessions')
            ->orderBy('rate_plan_id')->orderBy('position')->orderBy('id')
            ->get()
            ->map(fn (RatePlanActivity $activity): PackageActivityOptionData => PackageActivityOptionData::fromModel($activity))
            ->all());
    }
}
