<?php

namespace App\Services\Reservations;

use App\Models\Reservation;
use App\Services\Channels\ChannelBookingLink;

/**
 * Which details of a booking staff cannot change, because the Booking Engine or the channel manager set them.
 * See docs/12-reservations/11-booking-sources.md#change-the-details-of-a-booking.
 */
class BookingDetailLocks
{
    public function __construct(private ChannelBookingLink $channelBookingLink) {}

    public function locksSource(Reservation $reservation): bool
    {
        return $reservation->bookingSource->type->isBookingEngine() || $this->channelBookingLink->cameFromChannel($reservation);
    }

    public function locksReference(Reservation $reservation): bool
    {
        return $this->channelBookingLink->cameFromChannel($reservation);
    }
}
