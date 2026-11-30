<?php

namespace App\Data\Transportation;

use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Models\Property;
use App\Models\TransportRoute;
use Spatie\LaravelData\Data;

/**
 * One route in the breadcrumb switch menu of the route page.
 */
class TransportRouteSwitchData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public TransportMode $mode,
    ) {}

    public static function fromModel(TransportRoute $route): self
    {
        return new self(id: $route->id, name: $route->name, mode: $route->mode);
    }

    /**
     * The property's routes of the modes it uses, by mode, then name: the same order as the Routes tab.
     *
     * @return list<self>
     */
    public static function forProperty(Property $property): array
    {
        return array_values(TransportRoute::query()
            ->where('property_id', $property->id)
            ->whereIn('mode', array_map(fn (TransportMode $mode): string => $mode->value, Transportation::modes($property)))
            ->orderBy('mode')
            ->orderBy('name')
            ->get()
            ->map(fn (TransportRoute $route): self => self::fromModel($route))
            ->all());
    }
}
