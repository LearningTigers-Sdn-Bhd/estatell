<?php

namespace Database\Factories;

use App\Models\ChannelProperty;
use App\Models\ChannelReview;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChannelReview>
 */
class ChannelReviewFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel_property_id' => ChannelProperty::factory(),
            'property_id' => fn (array $attributes): int => (int) ChannelProperty::query()->whereKey($attributes['channel_property_id'])->value('property_id'),
            'external_review_id' => fake()->unique()->uuid(),
            'ota' => 'BookingCom',
            'overall_score' => '9.0',
            'content' => fake()->sentence(),
            'received_at' => now()->subDay(),
            'expires_at' => now()->addMonth(),
            'payload' => ['scores' => [['category' => 'clean', 'score' => 9.0], ['category' => 'staff', 'score' => 10.0]]],
        ];
    }
}
