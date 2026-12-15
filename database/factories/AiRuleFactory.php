<?php

namespace Database\Factories;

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
            'position' => fn (array $attributes): int => ((int) AiRule::query()->where('ai_rule_version_id', $attributes['ai_rule_version_id'])->max('position')) + 1,
            'is_locked' => false,
        ];
    }

    public function locked(): static
    {
        return $this->state(['is_locked' => true]);
    }
}
