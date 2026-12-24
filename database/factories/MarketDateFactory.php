<?php

namespace Database\Factories;

use App\Models\MarketCalendar;
use App\Models\MarketDate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MarketDate>
 */
class MarketDateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'market_calendar_id' => MarketCalendar::factory(),
            'property_id' => fn (array $attributes): ?int => MarketCalendar::query()->whereKey($attributes['market_calendar_id'])->value('property_id'),
            'name' => fake()->words(2, true),
            'starts_on' => '2026-11-29',
            'ends_on' => fn (array $attributes): string => $attributes['starts_on'],
            'city' => null,
            'may_change' => false,
        ];
    }

    public function inStates(string ...$states): static
    {
        return $this->afterCreating(fn (MarketDate $date) => $date->states()->createMany(
            array_map(fn (string $state): array => ['state' => $state], $states),
        ));
    }
}
