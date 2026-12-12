<?php

namespace App\Actions\Property;

use App\Models\Property;
use App\Models\User;
use App\Services\BookingEngine\MapsPlace;

class UpdatePropertyProfile
{
    /**
     * Save the property identity: name, address, contact details and location. The document prefix keeps
     * its value when the name changes. The coordinates come from the place read from the Google Maps link;
     * with no link they are cleared, and with a link but no place (the link did not change) they stay as they are.
     *
     * @param  array<string, mixed>  $attributes  Validated profile fields.
     */
    public function __invoke(User $actor, Property $property, array $attributes, ?string $googleMapsUrl, ?MapsPlace $place): void
    {
        $property->fill($attributes);
        $property->forceFill(['google_maps_url' => $googleMapsUrl]);

        if ($googleMapsUrl === null) {
            $property->forceFill(['latitude' => null, 'longitude' => null]);
        } elseif ($place !== null) {
            $property->forceFill(['latitude' => $place->latitude, 'longitude' => $place->longitude]);
        }

        $changes = $property->getDirty();

        if ($changes === []) {
            return;
        }

        $property->save();

        activity()
            ->performedOn($property)
            ->causedBy($actor)
            ->event('property.updated')
            ->withProperties(['property_id' => $property->id, 'changed' => array_keys($changes)])
            ->log('Property profile updated');
    }
}
