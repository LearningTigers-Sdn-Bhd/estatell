<?php

namespace App\Services\Channels;

use App\Models\ChannelConnection;
use App\Models\ChannelProperty;
use App\Models\ChannelRatePlanMapping;
use App\Models\ChannelRoomTypeMapping;

/**
 * Rooms of a Channex booking revision that are on an OTA rate not mapped at the channel manager (a `room_type_id` and no
 * `rate_plan_id`), such as Agoda's Dynamic Rates plan. They take the rate plan for unmapped rates of the connection the
 * revision came through (`channel_id`). See docs/21-channels/05-booking-ingestion.md#unmapped-ota-rates.
 */
class ChannelUnmappedRates
{
    /**
     * The mapping of the connection's plan for unmapped rates on each Channex room type with an unmapped room, keyed by
     * that Channex room type. Empty when no room is unmapped or the connection has no plan; a room type the plan is not
     * on is left out, so its room is refused. Runs no query when every room has a rate plan.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, ChannelRatePlanMapping>
     */
    public function mappings(ChannelProperty $channelProperty, array $payload): array
    {
        $roomTypes = array_values(array_unique(array_map(fn (array $room): string => (string) $room['room_type_id'], $this->unmappedRooms($payload))));

        if ($roomTypes === [] || blank($payload['channel_id'] ?? null)) {
            return [];
        }

        $ratePlanId = ChannelConnection::query()
            ->where('channel_property_id', $channelProperty->id)
            ->where('external_channel_id', (string) $payload['channel_id'])
            ->value('unmapped_rate_plan_id');

        if ($ratePlanId === null) {
            return [];
        }

        $plans = ChannelRatePlanMapping::query()
            ->where('channel_property_id', $channelProperty->id)
            ->where('rate_plan_id', $ratePlanId)
            ->with(['roomType', 'ratePlan'])
            ->get()
            ->keyBy('room_type_id');

        return ChannelRoomTypeMapping::query()
            ->where('channel_property_id', $channelProperty->id)
            ->whereIn('external_room_type_id', $roomTypes)
            ->whereIn('room_type_id', $plans->keys())
            ->pluck('room_type_id', 'external_room_type_id')
            ->map(fn (int $roomTypeId): ChannelRatePlanMapping => $plans->get($roomTypeId))
            ->all();
    }

    /**
     * A note for staff when a room was saved on the plan for unmapped rates, for example "Agoda rate 23818967 is not
     * mapped on the Channel Manager. Saved on OTA Rate at the Agoda price." Null when no room was.
     *
     * @param  array<string, mixed>  $payload
     */
    public function note(ChannelProperty $channelProperty, array $payload, string $channelName): ?string
    {
        $mappings = $this->mappings($channelProperty, $payload);
        $saved = array_values(array_filter($this->unmappedRooms($payload), fn (array $room): bool => isset($mappings[(string) $room['room_type_id']])));

        if ($saved === []) {
            return null;
        }

        $plan = $mappings[(string) $saved[0]['room_type_id']]->ratePlan->name;
        $codes = array_values(array_unique(array_filter(array_map(fn (array $room): string => (string) ($room['meta']['rate_plan_code'] ?? ''), $saved))));

        return $codes === []
            ? __('A :channel rate is not mapped on the Channel Manager. Saved on :plan at the :channel price.', ['channel' => $channelName, 'plan' => $plan])
            : __(':channel rate :codes is not mapped on the Channel Manager. Saved on :plan at the :channel price.', ['channel' => $channelName, 'codes' => implode(', ', $codes), 'plan' => $plan]);
    }

    /**
     * The rooms of the payload with a Channex room type and no Channex rate plan.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private function unmappedRooms(array $payload): array
    {
        $rooms = is_array($payload['rooms'] ?? null) ? array_filter($payload['rooms'], is_array(...)) : [];

        return array_values(array_filter($rooms, fn (array $room): bool => empty($room['rate_plan_id']) && ! empty($room['room_type_id'])));
    }
}
