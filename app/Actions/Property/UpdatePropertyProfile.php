<?php

namespace App\Actions\Property;

use App\Actions\BookingEngine\RefreshRoadDistances;
use App\Actions\Rates\SendHolidayRates;
use App\Models\Property;
use App\Models\User;
use App\Services\BookingEngine\MapsPlace;
use Illuminate\Support\Facades\DB;

class UpdatePropertyProfile
{
    public function __construct(private readonly RefreshRoadDistances $refreshRoadDistances, private readonly SendHolidayRates $sendHolidayRates) {}

    /**
     * Save the property identity: name, address, contact details and location. The document prefix keeps
     * its value when the name changes. The coordinates come from the place read from the Google Maps link;
     * with no link they are cleared, and with a link but no place (the link did not change) they stay as they are.
     * A new location measures the road distances to the nearby places again. A new state
     * has other holidays, which dynamic rates can follow.
     *
     * @param  array<string, mixed>  $attributes  Validated profile fields.
     */
    public function __invoke(User $actor, Property $property, array $attributes, ?string $googleMapsUrl, ?MapsPlace $place): void
    {
        $oldLocation = $this->location($property);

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

        DB::transaction(function () use ($actor, $property, $changes, $oldLocation): void {
            $property->save();

            activity()
                ->performedOn($property)
                ->causedBy($actor)
                ->event('property.updated')
                ->withProperties(['property_id' => $property->id, 'changed' => array_keys($changes)])
                ->log('Property profile updated');

            if (array_key_exists('state_code', $changes)) {
                ($this->sendHolidayRates)(propertyId: $property->id);
            }

            if ($this->location($property) !== $oldLocation) {
                ($this->refreshRoadDistances)($property);
            }
        });
    }

    /**
     * The coordinates as the database keeps them, so "4.21" and "4.2100000" are the same place.
     */
    private function location(Property $property): ?string
    {
        return $property->latitude === null || $property->longitude === null
            ? null
            : sprintf('%.7f,%.7f', (float) $property->latitude, (float) $property->longitude);
    }
}
