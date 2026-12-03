<?php

namespace App\Actions\Rates;

use App\Enums\PricingBasis;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\User;
use App\Services\Staff\StaffProperties;
use Illuminate\Support\Facades\DB;

class SaveRatePlanPackageLegs
{
    public function __construct(private StaffProperties $staffProperties) {}

    /**
     * Replace a package's suggested itinerary with the given stays, in order. Each stay is the plan's own lodge, a
     * partner lodge of the same group with a complimentary plan of that lodge, or a third-party hotel by name. An empty
     * list makes the package a one-lodge package again.
     *
     * Returns false, writing nothing, for an archived plan or one that is not a package; a list without exactly one stay
     * at the plan's lodge (a day package takes third-party stays only); the same partner lodge twice; a partner lodge outside the group or where the actor has no
     * access; or a partner plan that is not an active complimentary plan of that lodge. Logs
     * `rate_plan.package_legs_updated` when anything changed. See docs/09-packages/04-cross-property-packages.md#settings.
     *
     * @param  list<array{property_id: int|null, partner_rate_plan_id: int|null, default_nights: int, third_party_name: string|null}>  $legs
     */
    public function __invoke(User $actor, RatePlan $ratePlan, array $legs): bool
    {
        return DB::transaction(function () use ($actor, $ratePlan, $legs): bool {
            $ratePlan = RatePlan::query()->with('property')->lockForUpdate()->findOrFail($ratePlan->id);
            $property = $ratePlan->property;

            if ($ratePlan->archived_at !== null || $ratePlan->pricing_basis !== PricingBasis::Package) {
                return false;
            }

            $own = array_filter($legs, fn (array $leg): bool => $leg['property_id'] === $property->id);
            $partnerIds = array_values(array_filter(array_column($legs, 'property_id'), fn (?int $id): bool => $id !== null && $id !== $property->id));

            // A day package (a tour) has no stay at any lodge: its itinerary lists third-party stays only (TK05's Selingan night).
            $isDayPackage = $ratePlan->fixed_nights === 0;

            if ($isDayPackage ? ($own !== [] || $partnerIds !== []) : ($legs !== [] && count($own) !== 1)) {
                return false;
            }

            if (count($partnerIds) !== count(array_unique($partnerIds)) || ! $this->partnersAllowed($actor, $property, $partnerIds)) {
                return false;
            }

            $rows = [];

            foreach ($legs as $position => $leg) {
                $isPartner = $leg['property_id'] !== null && $leg['property_id'] !== $property->id;
                $isThirdParty = $leg['property_id'] === null;

                if ($isPartner && ! $this->isComplimentaryPlanOf($leg['partner_rate_plan_id'], $leg['property_id'])) {
                    return false;
                }

                if ($isThirdParty && trim((string) $leg['third_party_name']) === '') {
                    return false;
                }

                $rows[] = [
                    'property_id' => $property->id,
                    'rate_plan_id' => $ratePlan->id,
                    'leg_order' => $position + 1,
                    'leg_property_id' => $leg['property_id'],
                    'partner_rate_plan_id' => $isPartner ? $leg['partner_rate_plan_id'] : null,
                    'default_nights' => $leg['default_nights'],
                    'third_party_name' => $isThirdParty ? trim((string) $leg['third_party_name']) : null,
                ];
            }

            $before = $ratePlan->packageLegs()->get(['leg_order', 'leg_property_id', 'partner_rate_plan_id', 'default_nights', 'third_party_name'])->toArray();
            $after = array_map(fn (array $row): array => array_intersect_key($row, array_flip(['leg_order', 'leg_property_id', 'partner_rate_plan_id', 'default_nights', 'third_party_name'])), $rows);

            if ($before == $after) {
                return true;
            }

            $ratePlan->packageLegs()->delete();
            $now = now();
            DB::table('rate_plan_package_legs')->insert(array_map(fn (array $row): array => [...$row, 'created_at' => $now, 'updated_at' => $now], $rows));

            activity()
                ->performedOn($ratePlan)
                ->causedBy($actor)
                ->event('rate_plan.package_legs_updated')
                ->withProperties(['property_id' => $property->id])
                ->log('Package itinerary updated');

            return true;
        });
    }

    /**
     * Every partner lodge is in the plan's group and the actor has access there.
     *
     * @param  list<int>  $partnerIds
     */
    private function partnersAllowed(User $actor, Property $property, array $partnerIds): bool
    {
        if ($partnerIds === []) {
            return true;
        }

        if ($property->property_group_id === null) {
            return false;
        }

        $inGroup = Property::query()->where('property_group_id', $property->property_group_id)->whereIn('id', $partnerIds)->count();

        return $inGroup === count($partnerIds) && array_diff($partnerIds, $this->staffProperties->activePropertyIds($actor)) === [];
    }

    private function isComplimentaryPlanOf(?int $planId, int $propertyId): bool
    {
        return $planId !== null && RatePlan::query()
            ->where('property_id', $propertyId)
            ->whereKey($planId)
            ->whereNull('archived_at')
            ->where('is_complimentary', true)
            ->exists();
    }
}
