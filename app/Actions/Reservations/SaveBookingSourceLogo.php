<?php

namespace App\Actions\Reservations;

use App\Models\BookingSource;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Store, replace or remove the one logo of a booking source, on the public media disk. Every file gets a new name, so no
 * browser shows a stale logo. The icon or letters stay on the source and show again when the logo is removed. See
 * docs/12-reservations/11-booking-sources.md#badge.
 */
class SaveBookingSourceLogo
{
    /**
     * Removing a logo that is not there changes nothing and is not logged.
     */
    public function __invoke(User $actor, BookingSource $source, ?UploadedFile $file): void
    {
        if ($file === null && ! $source->hasMedia(BookingSource::LOGO)) {
            return;
        }

        if ($file === null) {
            $source->clearMediaCollection(BookingSource::LOGO);
        } else {
            $source->addMedia($file)->usingFileName(Str::lower((string) Str::ulid()).'.'.$file->extension())->toMediaCollection(BookingSource::LOGO);
        }

        activity()
            ->performedOn($source)
            ->causedBy($actor)
            ->event('booking_source.updated')
            ->withProperties(['property_id' => $source->property_id, 'changed' => ['badge_logo']])
            ->log($file === null ? 'Booking source logo removed' : 'Booking source logo uploaded');
    }
}
