<?php

namespace App\Services\Channels;

use App\Enums\ChannelPropertyStatus;
use App\Models\ChannelBookingRevision;
use App\Models\ChannelConnection;
use App\Models\PropertyOtaCredential;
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

    /** Whether the channel manager made this reservation, also after the property left the channel manager. */
    public function cameFromChannel(Reservation $reservation): bool
    {
        return ChannelBookingRevision::query()->where('reservation_id', $reservation->id)->exists();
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

    /**
     * The hotel's ID on the OTA the reservation was booked on: from the connection, or else from the login the owner
     * handed over, as the Channel Manager page shows it. Null when neither has one, or the source is on the Other channel.
     */
    public function otaPropertyId(Reservation $reservation): ?string
    {
        $channel = $reservation->loadMissing('bookingSource.otaChannel')->bookingSource->otaChannel;

        if ($channel === null || $channel->is_other) {
            return null;
        }

        $connection = ChannelConnection::query()
            ->whereRelation('channelProperty', 'property_id', $reservation->property_id)
            ->where('ota_channel_id', $channel->id)
            ->first();

        return ($connection === null ? null : ChannelHotelId::from($connection->settings ?? []))
            ?? PropertyOtaCredential::query()
                ->where('property_id', $reservation->property_id)
                ->where('ota_channel_id', $channel->id)
                ->value('property_code');
    }
}
