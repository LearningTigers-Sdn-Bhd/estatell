<?php

namespace App\Services\Property;

use App\Models\Property;
use App\Models\PropertyAgeGroup;
use Illuminate\Database\Eloquent\Collection;

/**
 * Splits a party by the property's age groups: a child whose age is in no group counts as an adult, as the rate
 * quote does. A property with no groups has adults only. See docs/02-property/04-age-groups.md.
 */
class GuestAges
{
    /**
     * The property's age groups, for a caller that splits many parties and reads them once.
     *
     * @return Collection<int, PropertyAgeGroup>
     */
    public function groups(Property $property): Collection
    {
        return PropertyAgeGroup::query()->where('property_id', $property->id)->get();
    }

    /**
     * @param  list<int>  $ages
     * @param  Collection<int, PropertyAgeGroup>|null  $groups  From `groups()`. Null reads them.
     * @return array{adults: int, childAges: list<int>, countedAsAdults: list<int>}
     */
    public function split(Property $property, int $adults, array $ages, ?Collection $groups = null): array
    {
        $groups ??= $this->groups($property);
        $childAges = [];
        $countedAsAdults = [];

        foreach ($ages as $age) {
            if ($groups->contains(fn (PropertyAgeGroup $group): bool => $age >= $group->min_age && $age <= $group->max_age)) {
                $childAges[] = $age;
            } else {
                $adults++;
                $countedAsAdults[] = $age;
            }
        }

        return ['adults' => $adults, 'childAges' => $childAges, 'countedAsAdults' => $countedAsAdults];
    }

    /**
     * The age from which a guest counts as an adult: one past the oldest age group, or null when the property has no
     * age groups, so every guest counts as an adult. An age in a gap between two groups also counts as an adult.
     *
     * @param  Collection<int, PropertyAgeGroup>|null  $groups  From `groups()`. Null reads them.
     */
    public function adultsFrom(Property $property, ?Collection $groups = null): ?int
    {
        $oldest = ($groups ?? $this->groups($property))->max('max_age');

        return $oldest === null ? null : (int) $oldest + 1;
    }
}
