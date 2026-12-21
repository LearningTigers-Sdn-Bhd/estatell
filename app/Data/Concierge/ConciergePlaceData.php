<?php

namespace App\Data\Concierge;

use App\Enums\PlaceDistanceKind;
use Spatie\LaravelData\Data;

/**
 * A place near the property, under the name and note the property gave it, and its distance when the property has a location: a short
 * walk, by road, or a straight line until those are known.
 */
class ConciergePlaceData extends Data
{
    public function __construct(
        public string $name,
        public ?string $description,
        public string $mapsUrl,
        public ?string $distance,
        public ?PlaceDistanceKind $distanceKind,
    ) {}
}
