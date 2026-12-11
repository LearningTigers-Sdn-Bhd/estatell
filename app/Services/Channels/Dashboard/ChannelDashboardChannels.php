<?php

namespace App\Services\Channels\Dashboard;

use App\Data\Channels\Dashboard\AdminChannelData;
use App\Data\Channels\Dashboard\AdminMappingData;
use App\Data\Channels\Dashboard\HotelChannelData;
use App\Data\Channels\Dashboard\HotelMappingData;
use App\Data\Shared\BadgeData;
use App\Enums\ChannelAlertEvent;
use App\Enums\ChannelOwnerStatus;
use App\Enums\RevisionKind;
use App\Models\ChannelAlert;
use App\Models\ChannelBookingRevision;
use App\Models\ChannelConnection;
use App\Models\ChannelOtaMapping;
use App\Models\ChannelProperty;
use App\Models\Property;
use App\Services\Channels\ChannelOtaOverview;
use Illuminate\Database\Eloquent\Collection;

/**
 * The OTA connections of the Channel Manager's Channels page, with their mapped rates and recent bookings.
 */
class ChannelDashboardChannels
{
    /** The days the booking count covers. */
    private const BOOKING_DAYS = 30;

    public function __construct(private ChannelOtaOverview $overview) {}

    /**
     * @return list<AdminChannelData>
     */
    public function forAdmin(?Property $property): array
    {
        $connections = $this->connections(ChannelProperty::query()->when($property !== null, fn ($query) => $query->where('property_id', $property->id))->pluck('id')->all());
        $bookings = $this->bookings($connections);
        $removals = ChannelAlert::query()
            ->whereIn('channel_property_id', $connections->pluck('channel_property_id')->unique()->all())
            ->where('event', ChannelAlertEvent::ChannelRemovalWarning)
            ->open()
            ->get()
            ->mapWithKeys(fn (ChannelAlert $alert): array => [(string) ($alert->payload['channel_id'] ?? '') => $alert->payload['removal_date'] ?? null]);

        return array_values($connections
            ->sortBy(fn (ChannelConnection $connection): string => mb_strtolower("{$connection->channelProperty->property->name} {$connection->otaChannel->name}"))
            ->map(fn (ChannelConnection $connection): AdminChannelData => new AdminChannelData(
                id: $connection->id,
                propertyCode: $connection->channelProperty->property->code,
                propertyName: $connection->channelProperty->property->name,
                since: $connection->activated_at?->toIso8601String(),
                mappedRates: $connection->otaMappings->count(),
                bookings: (int) ($bookings[(string) $connection->external_channel_id] ?? 0),
                removalDate: $removals[(string) $connection->external_channel_id] ?? null,
                ota: $this->overview->row($connection->otaChannel, $connection),
                mappings: array_values($connection->otaMappings->map(fn (ChannelOtaMapping $mapping): AdminMappingData => new AdminMappingData($mapping->ratePlanMapping->roomType->name, $mapping->ratePlanMapping->ratePlan->name, $mapping->occupancy, $mapping->ota_room_code, $mapping->ota_rate_code))->all()),
            ))->all());
    }

    /**
     * @return list<HotelChannelData>
     */
    public function forHotel(ChannelProperty $channelProperty): array
    {
        $connections = $this->connections([$channelProperty->id]);
        $bookings = $this->bookings($connections);

        return array_values($connections->map(fn (ChannelConnection $connection): HotelChannelData => new HotelChannelData(
            name: $connection->otaChannel->name,
            status: BadgeData::fromChannelOwnerStatus(ChannelOwnerStatus::fromConnection($connection->status, $channelProperty->status)),
            since: $connection->activated_at?->toIso8601String(),
            bookings: (int) ($bookings[(string) $connection->external_channel_id] ?? 0),
            mappings: array_values($connection->otaMappings->map(fn (ChannelOtaMapping $mapping): HotelMappingData => new HotelMappingData($mapping->ratePlanMapping->roomType->name, $mapping->ratePlanMapping->ratePlan->name, $mapping->occupancy))->all()),
        ))->all());
    }

    /**
     * @param  array<int, int>  $channelPropertyIds
     * @return Collection<int, ChannelConnection>
     */
    private function connections(array $channelPropertyIds): Collection
    {
        return ChannelConnection::query()
            ->whereIn('channel_property_id', $channelPropertyIds)
            ->with(['otaChannel', 'channelProperty.property', 'otaMappings.ratePlanMapping' => fn ($query) => $query->with(['roomType', 'ratePlan'])])
            ->orderBy('id')
            ->get();
    }

    /**
     * New bookings of the last 30 days, by the provider's connection id.
     *
     * @param  Collection<int, ChannelConnection>  $connections
     * @return array<string, int>
     */
    private function bookings(Collection $connections): array
    {
        if ($connections->isEmpty()) {
            return [];
        }

        return ChannelBookingRevision::query()
            ->whereIn('channel_property_id', $connections->pluck('channel_property_id')->unique()->all())
            ->where('kind', RevisionKind::New)
            ->where('created_at', '>=', now()->subDays(self::BOOKING_DAYS))
            ->selectRaw("payload->>'channel_id' as channel_id, count(distinct external_booking_id) as bookings")
            ->groupByRaw("payload->>'channel_id'")
            ->pluck('bookings', 'channel_id')
            ->all();
    }
}
