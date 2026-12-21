<?php

namespace App\Actions\Reservations;

use App\Models\BookingSource;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Store, replace or remove the one logo of a booking source, on the public media disk. Every file gets a new name, so no
 * browser shows a stale logo. The icon or letters stay on the source and show again when the logo is removed. See
 * docs/12-reservations/11-booking-sources.md#badge.
 */
class SaveBookingSourceLogo
{
    /**
     * Removing a logo that is not there changes nothing and is not logged.
     *
     * @throws BookingSourceLogoFailedException When the file cannot be stored, read as an image or removed. Nothing is logged then.
     */
    public function __invoke(User $actor, BookingSource $source, ?UploadedFile $file): void
    {
        if ($file === null && ! $source->hasMedia(BookingSource::LOGO)) {
            return;
        }

        $before = $source->getMedia(BookingSource::LOGO)->modelKeys();

        try {
            if ($file === null) {
                $source->clearMediaCollection(BookingSource::LOGO);
            } else {
                $source->addMedia($file)->usingFileName(Str::lower((string) Str::ulid()).'.'.$file->extension())->toMediaCollection(BookingSource::LOGO);
            }
        } catch (Throwable $exception) {
            $this->removeUnfinished($source, $before);

            throw new BookingSourceLogoFailedException($source, $exception);
        }

        activity()
            ->performedOn($source)
            ->causedBy($actor)
            ->event('booking_source.updated')
            ->withProperties(['property_id' => $source->property_id, 'changed' => ['badge_logo']])
            ->log($file === null ? 'Booking source logo removed' : 'Booking source logo uploaded');
    }

    /**
     * A file whose thumb could not be made leaves its media row behind, beside the logo from before.
     *
     * @param  array<int, int|string>  $before
     */
    private function removeUnfinished(BookingSource $source, array $before): void
    {
        rescue(fn () => $source->media()
            ->where('collection_name', BookingSource::LOGO)
            ->whereKeyNot($before)
            ->get()
            ->each(fn (Media $media) => $media->delete()));
    }
}
