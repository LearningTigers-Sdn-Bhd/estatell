<?php

namespace Database\Factories;

use App\Models\MarketCalendar;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MarketCalendar>
 */
class MarketCalendarFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'source' => null,
            'reminds_hotels' => false,
        ];
    }

    public function reminding(): static
    {
        return $this->state(fn (array $attributes) => ['reminds_hotels' => true]);
    }
}
