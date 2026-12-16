<?php

namespace Database\Factories;

use App\Enums\AiTestCheckKind;
use App\Enums\AiTool;
use App\Models\AiTestCaseCheck;
use App\Models\AiTestCaseTurn;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiTestCaseCheck>
 */
class AiTestCaseCheckFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ai_test_case_turn_id' => AiTestCaseTurn::factory(),
            'kind' => AiTestCheckKind::MustUseTool,
            'tool' => AiTool::PropertyFacts,
        ];
    }
}
