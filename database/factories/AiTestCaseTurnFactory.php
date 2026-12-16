<?php

namespace Database\Factories;

use App\Models\AiTestCase;
use App\Models\AiTestCaseTurn;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiTestCaseTurn>
 */
class AiTestCaseTurnFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ai_test_case_id' => AiTestCase::factory(),
            'position' => fn (array $attributes): int => ((int) AiTestCaseTurn::query()->where('ai_test_case_id', $attributes['ai_test_case_id'])->max('position')) + 1,
            'message' => 'What time is breakfast?',
            'judge_rule' => null,
        ];
    }
}
