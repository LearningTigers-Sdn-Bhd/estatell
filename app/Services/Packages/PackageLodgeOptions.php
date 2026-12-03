<?php

namespace App\Services\Packages;

use App\Data\Rates\PackageLodgeOptionData;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\User;
use App\Services\Staff\StaffProperties;

/**
 * The lodges a package's stays can be at, for the Itinerary tab and the New package booking page: the property itself,
 * then the other lodges of its group the user has access to, each with its active complimentary plans. Access is never
 * widened through the group. See docs/09-packages/04-cross-property-packages.md.
 */
class PackageLodgeOptions
{
    public function __construct(private StaffProperties $staffProperties) {}

    /**
     * @return list<PackageLodgeOptionData>
     */
    public function forUser(User $user, Property $property): array
    {
        $partners = $property->property_group_id === null ? collect() : Property::query()
            ->where('property_group_id', $property->property_group_id)
            ->whereKeyNot($property->id)
            ->whereIn('id', $this->staffProperties->activePropertyIds($user))
            ->orderBy('name')
            ->get();
        $plans = RatePlan::query()
            ->whereIn('property_id', $partners->pluck('id'))
            ->whereNull('archived_at')
            ->where('is_complimentary', true)
            ->orderBy('name')
            ->get()
            ->groupBy('property_id');

        return [
            new PackageLodgeOptionData($property->id, $property->name, true, []),
            ...$partners->map(fn (Property $partner): PackageLodgeOptionData => new PackageLodgeOptionData(
                $partner->id,
                $partner->name,
                false,
                array_values(($plans->get($partner->id) ?? collect())->map(fn (RatePlan $plan): array => ['value' => (string) $plan->id, 'label' => $plan->name])->all()),
            ))->values()->all(),
        ];
    }
}
