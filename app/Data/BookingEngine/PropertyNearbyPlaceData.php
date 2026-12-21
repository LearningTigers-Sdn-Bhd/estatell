<?php

namespace App\Data\BookingEngine;

use App\Enums\PlaceDistanceKind;
use App\Models\NearbyPlace;
use App\Services\BookingEngine\PlaceDistance;
use Spatie\LaravelData\Data;

/**
 * One nearby place on a property's Nearby places tab. The status is left out, because owners never see it.
 */
class PropertyNearbyPlaceData extends Data
{
    /**
     * @param  list<PlaceDistanceNoteData>  $distanceNotes
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $sharedName,
        public ?string $displayName,
        public ?string $description,
        public string $googleMapsUrl,
        public bool $active,
        public ?string $distance,
        public array $distanceNotes,
        public ?float $distanceKm,
        public ?PlaceDistanceKind $distanceKind,
    ) {}

    public static function fromModel(NearbyPlace $place): self
    {
        $distance = PlaceDistance::of($place);

        return new self(
            id: $place->id,
            name: $place->pivot->display_name ?? $place->name,
            sharedName: $place->name,
            displayName: $place->pivot?->display_name,
            description: $place->pivot?->description,
            googleMapsUrl: $place->google_maps_url,
            active: (bool) $place->pivot?->active,
            distance: $distance === null ? null : PlaceDistance::km($distance->km),
            distanceNotes: $distance?->staffNotes() ?? [],
            distanceKm: $distance?->km,
            distanceKind: $distance?->kind,
        );
    }
}
