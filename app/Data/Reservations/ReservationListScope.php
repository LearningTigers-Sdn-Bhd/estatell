<?php

namespace App\Data\Reservations;

use App\Models\Property;
use InvalidArgumentException;

/**
 * The properties a reservation list covers: one on the property's list, several in group mode. Each property has a day
 * shift: how many days its business date is after the date the filters were read with, so a view's relative dates
 * ("today", "from today") follow each property's own business date. A picked date has no shift. Properties with the
 * same shift share one condition in `ReservationDirectory`, so its queries do not grow with the properties. See
 * docs/12-reservations/18-list-views.md#phase-5-group-mode.
 */
final class ReservationListScope
{
    /**
     * @param  non-empty-list<Property>  $properties
     * @param  array<int, int>  $shifts  Days by property id; a missing property has none.
     */
    private function __construct(
        public readonly array $properties,
        private readonly array $shifts,
    ) {}

    /**
     * One property, or the scope given.
     */
    public static function of(Property|self $scope): self
    {
        return $scope instanceof self ? $scope : new self([$scope], []);
    }

    /**
     * Several properties, each with its day shift.
     *
     * @param  iterable<Property>  $properties
     * @param  array<int, int>  $shifts  Days by property id.
     */
    public static function properties(iterable $properties, array $shifts = []): self
    {
        $list = [];

        foreach ($properties as $property) {
            $list[] = $property;
        }

        if ($list === []) {
            throw new InvalidArgumentException('A reservation list needs at least one property.');
        }

        return new self($list, $shifts);
    }

    /**
     * @return non-empty-list<int>
     */
    public function ids(): array
    {
        return array_map(fn (Property $property): int => $property->id, $this->properties);
    }

    /**
     * The properties by day shift, in the order of their first property.
     *
     * @return non-empty-array<int, non-empty-list<Property>>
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
