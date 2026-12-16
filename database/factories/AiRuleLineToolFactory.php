<?php

namespace Database\Factories;

use App\Enums\AiTool;
use App\Models\AiRuleLine;
use App\Models\AiRuleLineTool;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiRuleLineTool>
 */
class AiRuleLineToolFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ai_rule_line_id' => AiRuleLine::factory(),
            'tool' => AiTool::HandOver,
        ];
    }
}
