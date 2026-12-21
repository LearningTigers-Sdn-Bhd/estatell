<?php

namespace App\Services\Channels\Dashboard;

use App\Data\Channels\Dashboard\AdminChannelData;
use App\Data\Channels\Dashboard\AdminMappingData;
use App\Data\Channels\Dashboard\HotelOtaData;
use App\Data\Shared\BadgeData;
use App\Enums\ChannelAlertEvent;
use App\Enums\ChannelOwnerStatus;
use App\Enums\RevisionKind;
use App\Enums\Tone;
use App\Models\ChannelAlert;
use App\Models\ChannelBookingRevision;
use App\Models\ChannelConnection;
use App\Models\ChannelOtaMapping;
use App\Models\ChannelProperty;
use App\Models\OtaChannel;
use App\Models\Property;
use App\Services\Channels\ChannelHotelId;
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
     * The hotel's OTAs: each one it has a connection or a login for. Connected means bookings and updates flow now;
     * mapped means at least one of its rooms and rates is linked to the OTA's.
     *
     * @return list<HotelOtaData>
     */
    public function otas(Property $property): array
    {
        $channelProperty = $property->channelProperty;
        $connections = $channelProperty === null ? collect() : $this->connections([$channelProperty->id])->keyBy('ota_channel_id');
        $credentials = $property->otaCredentials()->get()->keyBy('ota_channel_id');

        return array_values(OtaChannel::query()
            ->whereIn('id', $connections->keys()->merge($credentials->keys())->unique()->all())
            ->orderBy('sort_order')
            ->get()
            ->map(function (OtaChannel $channel) use ($connections, $credentials, $channelProperty): HotelOtaData {
                /** @var ChannelConnection|null $connection */
                $connection = $connections->get($channel->id);
                $connected = $connection !== null
                    && ChannelOwnerStatus::fromConnection($connection->status, $channelProperty->status) === ChannelOwnerStatus::Live;
                $mapped = $connection !== null && $connection->otaMappings->isNotEmpty();

                return new HotelOtaData(
                    name: $channel->name,
                    hotelId: ($connection === null ? null : ChannelHotelId::from($connection->settings ?? [])) ?? $credentials->get($channel->id)?->property_code,
                    connection: $connected ? new BadgeData('connected', __('Connected'), Tone::Success) : new BadgeData('not_connected', __('Not connected'), Tone::Neutral),
                    mapping: $mapped ? new BadgeData('mapped', __('Mapped'), Tone::Success) : new BadgeData('unmapped', __('Unmapped'), Tone::Warning),
                );
            })
            ->all());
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
