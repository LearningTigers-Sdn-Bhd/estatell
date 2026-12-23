<?php

namespace App\Services\BookingEngine;

use App\Enums\BookingHoldStatus;
use App\Enums\BookingSourceType;
use App\Models\BookingClient;
use App\Models\BookingHold;
use App\Models\Property;
use App\Models\Reservation;
use App\Services\Guests\GuestName;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finds any booking of a property from a number the guest has (our booking code, our reference or the OTA's number) and
 * the booker's email or name. A website booking answers with its hold, only to the client that made it and only with the
 * email, because the hold's token can cancel the booking. Any other booking answers with the reservation, which the guest
 * can only view. Two bookings that match answer nothing. See docs/29-booking-engine/02-api.md#find-a-booking.
 */
class GuestBookingLookup
{
    public function __construct(private GuestName $guestName) {}

    public function find(BookingClient $client, Property $property, string $reference, string $emailOrName): BookingHold|Reservation|null
    {
        $reference = trim($reference);
        $emailOrName = trim($emailOrName);

        if ($reference === '' || $emailOrName === '') {
            return null;
        }

        $matches = Reservation::query()
            ->with(['booker', 'bookingSource.otaChannel'])
            ->where('property_id', $property->id)
            ->where(fn (Builder $query) => $this->whereReference($query, $reference))
            ->get()
            ->filter(fn (Reservation $reservation): bool => $this->isBooker($reservation, $emailOrName))
            ->values();

        if ($matches->count() !== 1) {
            return null;
        }

        $reservation = $matches->firstOrFail();

        return $this->isWebsiteBooking($reservation) ? $this->hold($client, $reservation) : $reservation;
    }

    /**
     * Channex saves an OTA's number with a channel prefix ("BDC-9996013801"), but the guest knows it without one. Staff may
     * also save it without the prefix, so either side can have it. Two different prefixes never match.
     *
     * @param  Builder<Reservation>  $query
     */
    private function whereReference(Builder $query, string $reference): void
    {
        $typed = mb_strtolower($reference);

        $query->where('short_code', mb_strtoupper($reference))
            ->orWhereRaw('lower(reference) = ?', [$typed])
            ->orWhereRaw('lower(external_reference) = ?', [$typed])
            ->orWhereRaw("regexp_replace(lower(external_reference), '^[a-z]+-', '') = ?", [$typed])
            ->orWhereRaw('lower(external_reference) = ?', [(string) preg_replace('/^[a-z]+-/', '', $typed)]);
    }

    private function isBooker(Reservation $reservation, string $emailOrName): bool
    {
        $booker = $reservation->booker;

        if ($booker === null || $booker->anonymized_at !== null) {
            return false;
        }

        if (str_contains($emailOrName, '@')) {
            $email = mb_strtolower(trim((string) $booker->email));

            return $email !== '' && hash_equals($email, mb_strtolower($emailOrName));
        }

        return ! $this->isWebsiteBooking($reservation) && $this->guestName->isPartOf($emailOrName, $booker->full_name);
    }

    private function isWebsiteBooking(Reservation $reservation): bool
    {
        return $reservation->bookingSource->type === BookingSourceType::BookingEngine
            || BookingHold::query()->where('property_id', $reservation->property_id)->where('reservation_id', $reservation->id)->exists();
    }

    private function hold(BookingClient $client, Reservation $reservation): ?BookingHold
    {
        return BookingHold::query()
            ->where('booking_client_id', $client->id)
            ->where('property_id', $reservation->property_id)
            ->where('reservation_id', $reservation->id)
            ->where('status', BookingHoldStatus::Confirmed)
            ->first();
    }
}
