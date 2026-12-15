<?php

namespace Database\Factories;

use App\Models\AiRuleLine;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiRuleLine>
 */
class AiRuleLineFactory extends Factory
{
    /**
     * A line for every chat channel.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'position' => fn (array $attributes): int => ((int) AiRuleLine::query()->where('property_id', $attributes['property_id'])->max('position')) + 1,
            'channel' => null,
            'text' => fake()->sentence(),
        ];
    }

    public function channel(string $channel): static
    {
        return $this->state(['channel' => $channel]);
    }
}
