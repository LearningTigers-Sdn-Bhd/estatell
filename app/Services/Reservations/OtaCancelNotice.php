<?php

namespace App\Services\Reservations;

use App\Data\Reservations\OtaCancelNoticeData;
use App\Enums\BookingSourceType;
use App\Models\Reservation;
use App\Services\Channels\ChannelBookingLink;

/**
 * Whether a reservation was booked on an OTA, and what staff need to cancel it there. estatell cannot cancel a booking
 * on an OTA, so the cancel forms ask staff to do that first. See docs/18-front-desk/01-check-in-and-check-out.md#ota-bookings.
 */
class OtaCancelNotice
{
    public function __construct(private ChannelBookingLink $channelBookingLink) {}

    /** Null for a booking that was not made on an OTA. */
    public function for(Reservation $reservation): ?OtaCancelNoticeData
    {
        $otaName = $this->otaName($reservation);

        if ($otaName === null) {
            return null;
        }

        return new OtaCancelNoticeData(
            otaName: $otaName,
            bookingNumber: $this->channelBookingLink->otaBookingNumber($reservation) ?? $reservation->external_reference,
            propertyId: $this->channelBookingLink->otaPropertyId($reservation),
            isLinked: $this->channelBookingLink->isLinked($reservation),
        );
    }

    /** The OTA's name, or the property's own name for a source on the Other channel, such as Traveloka. */
    public function otaName(Reservation $reservation): ?string
    {
        $source = $reservation->loadMissing('bookingSource.otaChannel')->bookingSource;

        if ($source->type !== BookingSourceType::Ota) {
            return null;
        }

        return $source->otaChannel === null || $source->otaChannel->is_other ? $source->name : $source->otaChannel->name;
    }
}
