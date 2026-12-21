<?php

namespace Database\Factories;

use App\Enums\ChannelMessageSender;
use App\Models\ChannelMessageThread;
use App\Models\ChannelProperty;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChannelMessageThread>
 */
class ChannelMessageThreadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel_property_id' => ChannelProperty::factory(),
            'property_id' => fn (array $attributes): int => (int) ChannelProperty::query()->whereKey($attributes['channel_property_id'])->value('property_id'),
            'external_thread_id' => fake()->unique()->uuid(),
            'external_booking_id' => fake()->uuid(),
            'provider' => 'BookingCom',
            'guest_name' => fake()->name(),
            'is_closed' => false,
            'last_sender' => ChannelMessageSender::Guest,
            'last_message_at' => now(),
            'message_count' => 1,
        ];
    }
}
