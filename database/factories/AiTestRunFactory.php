<?php

namespace Database\Factories;

use App\Enums\AiTestRunStatus;
use App\Models\AiRuleVersion;
use App\Models\AiTestRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiTestRun>
 */
class AiTestRunFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ai_rule_version_id' => AiRuleVersion::factory(),
            'status' => AiTestRunStatus::Finished,
            'cost_micros' => 0,
            'started_by_user_id' => null,
            'started_at' => now(),
            'finished_at' => now(),
        ];
    }
}
