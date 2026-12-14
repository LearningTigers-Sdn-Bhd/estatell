<?php

namespace Database\Factories;

use App\Models\ConciergeQuote;
use App\Models\ConciergeQuoteRoom;
use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ConciergeQuoteRoom> */
class ConciergeQuoteRoomFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'concierge_quote_id' => ConciergeQuote::factory(),
            'position' => 1,
            'room_type_id' => fn (array $attributes): int => RoomType::factory()->create([
                'property_id' => ConciergeQuote::query()->whereKey($attributes['concierge_quote_id'])->value('property_id'),
            ])->id,
            'adults' => 2,
            'line_total' => '200.00',
        ];
    }
}
