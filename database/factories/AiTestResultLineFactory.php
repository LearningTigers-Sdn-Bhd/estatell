<?php

namespace Database\Factories;

use App\Enums\AiTestLineKind;
use App\Models\AiTestResult;
use App\Models\AiTestResultLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiTestResultLine>
 */
class AiTestResultLineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ai_test_result_id' => AiTestResult::factory(),
            'attempt' => 1,
            'position' => fn (array $attributes): int => ((int) AiTestResultLine::query()->where('ai_test_result_id', $attributes['ai_test_result_id'])->where('attempt', $attributes['attempt'])->max('position')) + 1,
            'kind' => AiTestLineKind::Guest,
            'text' => 'What time is breakfast?',
            'passed' => null,
        ];
    }
}
