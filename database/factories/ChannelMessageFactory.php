<?php

namespace Database\Factories;

use App\Enums\ChannelMessageSender;
use App\Models\ChannelMessage;
use App\Models\ChannelMessageThread;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChannelMessage>
 */
class ChannelMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel_message_thread_id' => ChannelMessageThread::factory(),
            'external_message_id' => fake()->unique()->uuid(),
            'sender' => ChannelMessageSender::Guest,
            'body' => fake()->sentence(),
            'sent_at' => now(),
        ];
    }
}
