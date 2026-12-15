<?php

namespace Database\Factories;

use App\Models\AiRule;
use App\Models\AiRuleBlock;
use App\Models\AiRuleConnection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiRuleConnection>
 */
class AiRuleConnectionFactory extends Factory
{
    /**
     * An arrow on the "next" exit. Use between() to join two blocks of one rule.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ai_rule_id' => AiRule::factory(),
            'from_block_id' => fn (array $attributes): int => AiRuleBlock::factory()->create(['ai_rule_id' => $attributes['ai_rule_id']])->id,
            'exit' => 'next',
            'to_block_id' => fn (array $attributes): int => AiRuleBlock::factory()->create(['ai_rule_id' => $attributes['ai_rule_id']])->id,
        ];
    }

    public function between(AiRuleBlock $from, AiRuleBlock $to, string $exit = 'next'): static
    {
        return $this->state([
            'ai_rule_id' => $from->ai_rule_id,
            'from_block_id' => $from->id,
            'exit' => $exit,
            'to_block_id' => $to->id,
        ]);
    }
}
