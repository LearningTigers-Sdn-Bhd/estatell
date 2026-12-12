<?php

namespace App\Actions\BookingEngine;

use App\Models\Property;
use App\Models\User;

/**
 * Save the General tab: the web address slug. The location and About text are on the property profile. The request
 * refuses a slug change once the site is published, so only an admin can do that.
 */
class SaveBookingWebsiteGeneral
{
    public function __invoke(Property $property, User $actor, string $slug): void
    {
        $property->forceFill(['slug' => $slug])->save();

        if (! $property->wasChanged('slug')) {
            return;
        }

        activity()
            ->performedOn($property)
            ->causedBy($actor)
            ->event('booking-website.general-saved')
            ->withProperties(['slug' => $property->slug])
            ->log('Booking website general settings saved');
    }
}
