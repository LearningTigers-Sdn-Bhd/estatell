<?php

namespace App\Actions\AiAssistant;

use App\Enums\AiTestResultStatus;
use App\Enums\AiTestRunStatus;
use App\Models\AiTestResult;
use App\Services\AiAssistant\AiTemplateRules;
use App\Services\AiAssistant\AiTestAttempt;
use App\Services\AiAssistant\AiTestChecks;
use App\Services\AiAssistant\AiTestScore;
use RuntimeException;

/**
 * Runs one queued AI test case and saves its result: up to 3 plays, see `AiTestChecks::score`. Returns false when the
 * result is gone (its case or draft was deleted) or another worker has it. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#running.
 */
class RunAiTestCase
{
    public function __construct(
        private readonly AiTemplateRules $rules,
        private readonly AiTestChecks $checks,
        private readonly PlayAiTestCase $play,
        private readonly SaveAiTestResult $saveResult,
    ) {}

    public function __invoke(int $runId, int $resultId): bool
    {
        $claimed = AiTestResult::query()
            ->whereKey($resultId)
            ->where('status', AiTestResultStatus::Queued)
            ->whereRelation('run', 'status', AiTestRunStatus::Running)
            ->update(['status' => AiTestResultStatus::Running]);
        $result = $claimed === 1 ? AiTestResult::query()->with(['run.version', 'testCase'])->find($resultId) : null;

        if ($result === null) {
            ($this->saveResult)($runId, $resultId, null);

            return false;
        }

        $result->run->touch();
        $rules = $this->rules->forVersion($result->run->version);

        /** @var list<AiTestAttempt> $attempts */
        $attempts = [];

        try {
            $score = $this->checks->score(function () use ($result, $rules, &$attempts): bool {
                $attempt = ($this->play)($result->testCase, $rules);
                $attempts[] = $attempt;

                return $attempt->passed ?? throw new RuntimeException('The AI did not answer.');
            });
        } catch (RuntimeException $exception) {
            // Only our own exception: every other one fails the job, which saves the result as Could not run.
            if ($attempts === [] || $attempts[array_key_last($attempts)]->passed !== null) {
                throw $exception;
            }

            $score = null;
        }

        ($this->saveResult)($runId, $resultId, $this->statusOf($score), $score, $attempts);

        return true;
    }

    private function statusOf(?AiTestScore $score): AiTestResultStatus
    {
        return match ($score?->passed()) {
            true => AiTestResultStatus::Passed,
            false => AiTestResultStatus::Failed,
            null => AiTestResultStatus::CouldNotRun,
        };
    }
}
