<?php

namespace Database\Factories;

use App\Models\ConciergeQuote;
use App\Models\ConciergeQuoteRoom;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ConciergeQuote> */
class ConciergeQuoteFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'token' => Str::random(40),
            'rate_plan_id' => fn (array $attributes): int => RatePlan::factory()->create(['property_id' => $attributes['property_id']])->id,
            'arrival_date' => now()->addDays(20)->toDateString(),
            'departure_date' => now()->addDays(22)->toDateString(),
            'quoted_total' => '200.00',
            'expires_at' => now()->addHours(24),
        ];
    }

    /**
     * Every quote has a room 1. Give one with `has(ConciergeQuoteRoom::factory()->state([...]), 'rooms')`, or a room of
     * a new room type for two adults at the quoted total is made.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (ConciergeQuote $quote): void {
            if ($quote->rooms()->exists()) {
                return;
            }

            ConciergeQuoteRoom::factory()->for($quote, 'quote')->create([
                'room_type_id' => RoomType::factory()->create(['property_id' => $quote->property_id])->id,
                'line_total' => $quote->quoted_total,
            ]);
        });
    }

    public function expired(): static
    {
        return $this->state(['expires_at' => now()->subMinute()]);
    }
}
