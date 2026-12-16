<?php

namespace Database\Factories;

use App\Enums\AiPlace;
use App\Models\AiTemplate;
use App\Models\AiTestCase;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiTestCase>
 */
class AiTestCaseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ai_template_id' => AiTemplate::factory(),
            'position' => fn (array $attributes): int => ((int) AiTestCase::query()->where('ai_template_id', $attributes['ai_template_id'])->max('position')) + 1,
            'group_name' => 'Facts',
            'name' => 'Asks about breakfast',
            'place' => AiPlace::ConciergeLobby,
            'teen_age_group' => false,
            'max_quote_rooms' => null,
        ];
    }
}
