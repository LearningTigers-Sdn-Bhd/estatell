<?php

namespace App\Actions\Property;

use App\Models\Property;
use App\Models\User;

class UpdateBookingSummarySettings
{
    /**
     * Save what the booking summary shows. See docs/12-reservations/08-booking-summary.md#settings.
     *
     * @param  array<string, bool>  $attributes  Validated switches.
     */
    public function __invoke(User $actor, Property $property, array $attributes): void
    {
        $settings = $property->bookingSummarySetting;
        $settings->fill($attributes);
        $changes = $settings->getDirty();

        if ($changes === []) {
            return;
        }

        $settings->save();

        activity()
            ->performedOn($settings)
            ->causedBy($actor)
            ->event('booking_summary_settings.updated')
            ->withProperties(['property_id' => $property->id, 'changed' => array_keys($changes)])
            ->log('Booking summary settings updated');
    }
}
