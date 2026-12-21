<?php

namespace App\Data\Concierge;

use Spatie\LaravelData\Data;

/**
 * A place near the property, under the name and note the property gave it, and its distance when the property has a location: by road, or direct
 * until the road distance is known.
 */
class ConciergePlaceData extends Data
{
    public function __construct(
        public string $name,
        public ?string $description,
        public string $mapsUrl,
        public ?string $distance,
        public bool $byRoad,
    ) {}
}
