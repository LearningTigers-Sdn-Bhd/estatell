<?php

namespace App\Data\Reservations;

use App\Models\Property;

/**
 * The properties a reservation list covers: one on the property's list, several in group mode. Each property has a day
 * shift: how many days its business date is after the date the filters were read with, so a view's relative dates
 * ("today", "from today") follow each property's own business date. A picked date has no shift. Properties with the
 * same shift share one condition in `ReservationDirectory`, so its queries do not grow with the properties. A search by
 * guest name, email or phone looks only at the properties whose role shows guests (`guestPropertyIds`). See
 * docs/12-reservations/18-list-views.md#phase-5-group-mode.
 */
final class ReservationListScope
{
    /**
     * @param  list<Property>  $properties
     * @param  array<int, int>  $shifts  Days by property id; a missing property has none.
     * @param  list<int>|null  $guestPropertyIds  Where a search may match guests; null for every property.
     */
    private function __construct(
        public readonly array $properties,
        private readonly array $shifts,
        private readonly ?array $guestPropertyIds = null,
    ) {}

    /**
     * One property, or the scope given.
     */
    public static function of(Property|self $scope): self
    {
        return $scope instanceof self ? $scope : new self([$scope], []);
    }

    /**
     * Several properties, each with its day shift. None lists nothing, as for a group whose roles show no reservations.
     *
     * @param  iterable<Property>  $properties
     * @param  array<int, int>  $shifts  Days by property id.
     * @param  list<int>|null  $guestPropertyIds  Where a search may match guests; null for every property.
     */
    public static function properties(iterable $properties, array $shifts = [], ?array $guestPropertyIds = null): self
    {
        $list = [];

        foreach ($properties as $property) {
            $list[] = $property;
        }

        return new self($list, $shifts, $guestPropertyIds);
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return array_map(fn (Property $property): int => $property->id, $this->properties);
    }

    /**
     * The properties where a search may match guests, in scope order.
     *
     * @return list<Property>
     */
    public function guestProperties(): array
    {
        return $this->guestPropertyIds === null
            ? $this->properties
            : array_values(array_filter($this->properties, fn (Property $property): bool => in_array($property->id, $this->guestPropertyIds, true)));
    }

    /**
     * The properties by day shift, in the order of their first property.
     *
     * @return array<int, non-empty-list<Property>>
     */
    public function byShift(): array
    {
        $parts = [];

        foreach ($this->properties as $property) {
            $parts[$this->shifts[$property->id] ?? 0][] = $property;
        }

        return $parts;
    }
}
