<?php

namespace Database\Factories;

use App\Enums\AiRuleBlockKind;
use App\Enums\AiTool;
use App\Models\AiRule;
use App\Models\AiRuleBlock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiRuleBlock>
 */
class AiRuleBlockFactory extends Factory
{
    /**
     * An ALWAYS block.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ai_rule_id' => AiRule::factory(),
            'kind' => AiRuleBlockKind::Always,
            'name' => fake()->words(3, true),
            'wording' => fake()->sentence(),
            'tool' => null,
            'x' => 0,
            'y' => 0,
        ];
    }

    public function kind(AiRuleBlockKind $kind): static
    {
        return $this->state(['kind' => $kind]);
    }

    public function tool(AiTool $tool): static
    {
        return $this->state(['kind' => AiRuleBlockKind::Tool, 'tool' => $tool, 'wording' => null]);
    }
}
