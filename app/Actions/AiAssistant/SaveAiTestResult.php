<?php

namespace App\Actions\AiAssistant;

use App\Enums\AiTestResultStatus;
use App\Enums\AiTestRunStatus;
use App\Models\AiTestResult;
use App\Models\AiTestRun;
use App\Services\AiAssistant\AiTestAttempt;
use App\Services\AiAssistant\AiTestScore;
use Illuminate\Support\Facades\DB;

/**
 * Saves how one case of a run went, adds its cost to the run, and finishes the run after its last case. With a null
 * status it saves no result and only checks whether the run is done, for a case that was deleted while it waited.
 */
class SaveAiTestResult
{
    /**
     * @param  list<AiTestAttempt>  $attempts
     */
    public function __invoke(int $runId, int $resultId, ?AiTestResultStatus $status, ?AiTestScore $score = null, array $attempts = []): void
    {
        DB::transaction(function () use ($runId, $resultId, $status, $score, $attempts): void {
            $run = AiTestRun::query()->lockForUpdate()->find($runId);

            if ($run === null || $run->status !== AiTestRunStatus::Running) {
                return;
            }

            $result = $status === null ? null : AiTestResult::query()->whereIn('status', AiTestResultStatus::open())->lockForUpdate()->find($resultId);

            if ($status !== null && $result !== null) {
                $this->save($result, $status, $score, $attempts);
            }

            $run->cost_micros += array_sum(array_map(fn (AiTestAttempt $attempt): int => $attempt->micros, $attempts));

            if ($run->results()->whereIn('status', AiTestResultStatus::open())->doesntExist()) {
                $run->fill(['status' => AiTestRunStatus::Finished, 'finished_at' => now()]);
            }

            $run->updated_at = now();
            $run->save();
        });
    }

    /**
     * @param  list<AiTestAttempt>  $attempts
     */
    private function save(AiTestResult $result, AiTestResultStatus $status, ?AiTestScore $score, array $attempts): void
    {
        $reasons = array_filter(array_map(fn (AiTestAttempt $attempt): ?string => $attempt->reason, $attempts));
        $result->update([
            'status' => $status,
            'runs_passed' => $score->runsPassed ?? 0,
            'runs_total' => $score->runsTotal ?? 0,
            'reason' => match ($status) {
                AiTestResultStatus::Failed => array_first($reasons),
                AiTestResultStatus::CouldNotRun => $attempts === [] ? __('The test stopped. Run it again.') : __('The AI did not answer. Run it again.'),
                default => null,
            },
        ]);

        foreach ($attempts as $index => $attempt) {
            $result->lines()->createMany(array_map(
                fn (array $line, int $at): array => [...$line, 'attempt' => $index + 1, 'position' => $at + 1],
                $attempt->lines,
                array_keys($attempt->lines),
            ));
        }
    }
}
