<?php

namespace Database\Factories;

use App\Enums\AiRuleTrigger;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AiRule>
 */
class AiRuleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ai_rule_version_id' => AiRuleVersion::factory(),
            'key' => (string) Str::uuid(),
            'trigger' => AiRuleTrigger::Always,
            'question' => null,
            'position' => fn (array $attributes): int => ((int) AiRule::query()->where('ai_rule_version_id', $attributes['ai_rule_version_id'])->max('position')) + 1,
            'is_locked' => false,
        ];
    }

    /**
     * A When rule for the guest's question, such as "asks about weddings".
     */
    public function forQuestion(?string $question): static
    {
        return $this->state(['trigger' => AiRuleTrigger::When, 'question' => $question]);
    }

    public function locked(): static
    {
        return $this->state(['is_locked' => true]);
    }
}
