<?php

namespace Database\Factories;

use App\Enums\AiRuleBlockKind;
use App\Models\AiRuleBlock;
use App\Models\AiRuleBlockNeed;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiRuleBlockNeed>
 */
class AiRuleBlockNeedFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ai_rule_block_id' => AiRuleBlock::factory()->kind(AiRuleBlockKind::Need),
            'position' => fn (array $attributes): int => ((int) AiRuleBlockNeed::query()->where('ai_rule_block_id', $attributes['ai_rule_block_id'])->max('position')) + 1,
            'wording' => fake()->words(3, true),
        ];
    }
}
