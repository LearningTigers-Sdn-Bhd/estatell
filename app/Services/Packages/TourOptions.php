<?php

namespace App\Services\Packages;

use App\Data\Facilities\TourOptionData;
use App\Models\Property;
use App\Models\RatePlan;
use App\Services\Rates\CompanyRateAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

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
        return array_values($this->plans($property)
            ->filter(fn (RatePlan $plan): bool => $this->companyRateAccess->deskAllows($plan, $companyId))
            ->map(fn (RatePlan $plan): TourOptionData => TourOptionData::fromModel($plan))
            ->all());
    }

    /**
     * Every tour the Sheet could offer, whoever pays.
     *
     * @return Collection<int, RatePlan>
     */
    public function plans(Property $property): Collection
    {
        return $this->bookable($property)
            ->with(['tourFacility.sessions' => fn ($sessions) => $sessions->ordered(), 'companies:id', 'packageLegs'])
            ->ordered()
            ->get();
    }

    /**
     * The facilities that at least one active tour runs on, whoever may book it: the Book flow offers Day tour on these.
     *
     * @return list<int>
     */
    public function facilityIds(Property $property): array
    {
        return array_values($this->bookable($property)
            ->distinct()
            ->orderBy('tour_facility_id')
            ->pluck('tour_facility_id')
            ->map(intval(...))
            ->all());
    }

    /**
     * The property's active day packages with an active facility.
     *
     * @return Builder<RatePlan>
     */
    private function bookable(Property $property): Builder
    {
        return RatePlan::query()
            ->where('property_id', $property->id)
            ->dayPackages()
            ->whereNull('archived_at')
            ->whereHas('tourFacility', fn ($facilities) => $facilities->where('active', true));
    }
}
