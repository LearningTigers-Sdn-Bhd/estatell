<?php

namespace Database\Factories;

use App\Enums\AiTestResultStatus;
use App\Models\AiTestCase;
use App\Models\AiTestResult;
use App\Models\AiTestRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiTestResult>
 */
class AiTestResultFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ai_test_run_id' => AiTestRun::factory(),
            'ai_test_case_id' => AiTestCase::factory(),
            'status' => AiTestResultStatus::Passed,
            'runs_passed' => 1,
            'runs_total' => 1,
            'reason' => null,
        ];
    }
}
