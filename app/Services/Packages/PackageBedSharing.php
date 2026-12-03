<?php

namespace App\Services\Packages;

use App\Data\Packages\PackageLineInputData;
use App\Enums\AgeBandPricing;
use App\Enums\SellUnit;
use App\Models\PropertyAgeGroup;
use App\Models\RatePlan;
use App\Models\RoomType;

/**
 * A child the package lets stay free (an infant, priced Free on the plan or its parent) does not take a dorm bed of its
 * own: it shares an adult's bed of the same room type, so it is not refused for a 0.00 bed that cannot carry the meals,
 * and the dorm keeps the bed. A child with a price keeps its own bed. A free child with no adult bed to share keeps its
 * bed line. See docs/12-reservations/03-bed-bookings.md#children.
 */
class PackageBedSharing
{
    /**
     * @param  list<PackageLineInputData>  $lines
     * @return list<PackageLineInputData>
     */
    public function lines(RatePlan $plan, array $lines): array
    {
        $pricingPlan = $plan->parent_rate_plan_id === null ? $plan : $plan->loadMissing('parent')->parent;
        $free = $pricingPlan->childPrices()->where('pricing', AgeBandPricing::Free)->pluck('property_age_group_id')->all();

        if ($free === []) {
            return $lines;
        }

        $groups = PropertyAgeGroup::query()->where('property_id', $plan->property_id)->get();
        $beds = RoomType::query()->whereIn('id', array_map(fn (PackageLineInputData $line): int => $line->roomTypeId, $lines))->where('sell_unit', SellUnit::Bed)->pluck('id')->all();
        $isFreeChildBed = function (PackageLineInputData $line) use ($beds, $groups, $free): bool {
            if ($line->adults !== 0 || count($line->childAges) !== 1 || ! in_array($line->roomTypeId, $beds, true)) {
                return false;
            }

            $group = $groups->first(fn (PropertyAgeGroup $group): bool => $line->childAges[0] >= $group->min_age && $line->childAges[0] <= $group->max_age);

            return $group !== null && in_array($group->id, $free, true);
        };

        $kept = [];
        $infants = [];

        foreach ($lines as $line) {
            if ($isFreeChildBed($line)) {
                $infants[] = $line;
            } else {
                $kept[] = $line;
            }
        }

        foreach ($infants as $infant) {
            $index = array_find_key($kept, fn (PackageLineInputData $line): bool => $line->roomTypeId === $infant->roomTypeId && $line->adults === 1 && $line->childAges === []);

            if ($index === null) {
                $kept[] = $infant;

                continue;
            }

            $adultBeds = $kept[$index];
            $shared = new PackageLineInputData(roomTypeId: $adultBeds->roomTypeId, adults: 1, childAges: $infant->childAges);
            $rest = $adultBeds->beds > 1 ? [new PackageLineInputData(roomTypeId: $adultBeds->roomTypeId, adults: 1, beds: $adultBeds->beds - 1)] : [];
            array_splice($kept, $index, 1, [$shared, ...$rest]);
        }

        return $kept;
    }
}
