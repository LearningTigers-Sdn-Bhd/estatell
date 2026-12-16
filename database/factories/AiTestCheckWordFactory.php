<?php

namespace Database\Factories;

use App\Enums\AiTestCheckKind;
use App\Models\AiTestCaseCheck;
use App\Models\AiTestCheckWord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiTestCheckWord>
 */
class AiTestCheckWordFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ai_test_case_check_id' => AiTestCaseCheck::factory()->state(['kind' => AiTestCheckKind::SaysOneOf, 'tool' => null]),
            'position' => fn (array $attributes): int => ((int) AiTestCheckWord::query()->where('ai_test_case_check_id', $attributes['ai_test_case_check_id'])->max('position')) + 1,
            'word' => '7 am',
        ];
    }
}
