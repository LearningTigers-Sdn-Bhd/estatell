<?php

namespace App\Data\Channels;

use App\Models\ChannelConnection;
use App\Models\ChannelRatePlanMapping;
use Spatie\LaravelData\Data;

/**
 * One estatell rate plan that is on the channel manager for the property, as a choice for bookings on unmapped OTA rates.
 */
class ChannelRatePlanChoiceData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
    ) {}

    /**
     * The rate plans on the channel manager for the connection's property, each once, by name.
     *
     * @return list<self>
     */
    public static function forConnection(ChannelConnection $connection): array
    {
        return array_values($connection->channelProperty->ratePlanMappings()->with('ratePlan')->get()
            ->unique('rate_plan_id')
            ->sortBy(fn (ChannelRatePlanMapping $mapping): string => $mapping->ratePlan->name)
            ->map(fn (ChannelRatePlanMapping $mapping): self => new self($mapping->rate_plan_id, $mapping->ratePlan->name))
            ->all());
    }
}
