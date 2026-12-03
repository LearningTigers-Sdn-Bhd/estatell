<?php

namespace App\Services\Packages;

use App\Data\Facilities\TourOptionData;
use App\Models\Property;
use App\Models\RatePlan;
use App\Services\Rates\CompanyRateAccess;

/**
 * The tours the Book tour Sheet offers to a payer: the property's active day packages with an active facility, that the
 * payer's company (or no company) may use, as the booking form offers plans. See docs/09-packages/05-day-packages.md.
 */
class TourOptions
{
    public function __construct(private CompanyRateAccess $companyRateAccess) {}

    /**
     * @return list<TourOptionData>
     */
    public function for(Property $property, ?int $companyId): array
    {
        return array_values(RatePlan::query()
            ->where('property_id', $property->id)
            ->dayPackages()
            ->whereNull('archived_at')
            ->whereHas('tourFacility', fn ($facilities) => $facilities->where('active', true))
            ->with(['tourFacility.sessions' => fn ($sessions) => $sessions->ordered(), 'companies:id', 'packageLegs'])
            ->ordered()
            ->get()
            ->filter(fn (RatePlan $plan): bool => $this->companyRateAccess->deskAllows($plan, $companyId))
            ->map(fn (RatePlan $plan): TourOptionData => TourOptionData::fromModel($plan))
            ->all());
    }
}
