<?php

namespace App\Services\Channels;

use App\Enums\ChannelPropertyStatus;
use App\Models\ChannelBookingRevision;
use App\Models\Reservation;

/**
 * How a reservation is tied to the channel manager, through the booking revisions that were saved on it.
 */
class ChannelBookingLink
{
    /** Whether later messages of the OTA, such as a cancellation, still reach this reservation. */
    public function isLinked(Reservation $reservation): bool
    {
        return ChannelBookingRevision::query()
            ->where('reservation_id', $reservation->id)
            ->whereHas('channelProperty', fn ($query) => $query
                ->where('property_id', $reservation->property_id)
                ->where('status', '!=', ChannelPropertyStatus::NotSynced->value))
            ->exists();
    }

    /** The number the OTA gave the booking, without the prefix the channel manager adds. Null when none was sent. */
    public function otaBookingNumber(Reservation $reservation): ?string
    {
        $payload = ChannelBookingRevision::query()
            ->where('reservation_id', $reservation->id)
            ->whereRelation('channelProperty', 'property_id', $reservation->property_id)
            ->latest('id')
            ->first()?->payload;
        $number = $payload['ota_reservation_code'] ?? null;

        return filled($number) ? (string) $number : null;
    }
}
