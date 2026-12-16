<?php

namespace App\Actions\AiAssistant;

use App\Enums\AiTestResultStatus;
use App\Enums\AiTestRunStatus;
use App\Jobs\RunAiTestCaseJob;
use App\Models\AiTemplate;
use App\Models\AiTestResult;
use App\Models\AiTestRun;
use App\Models\User;
use App\Services\AiAssistant\AiTemplateRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Starts a run of a template's test cases: all of them, one group, one case, or those that failed or could not run. Each
 * case is one queued job. The new result of a case replaces its last one. Returns null, writing nothing, when a run of
 * this template is going, when it has no rules, or when no case matches. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#running.
 */
class StartAiTestRun
{
    public function __construct(
        private readonly ReadyAiTestHotel $readyHotel,
        private readonly AiTemplateRules $rules,
    ) {}

    public function __invoke(User $admin, AiTemplate $template, ?string $group = null, ?int $caseId = null, bool $failedOnly = false): ?AiTestRun
    {
        if (AiTestRun::query()->ofTemplate($template)->active()->exists()) {
            return null;
        }

        // Before the run is active, as an active run stops the refresh.
        ($this->readyHotel)();

        return DB::transaction(function () use ($admin, $template, $group, $caseId, $failedOnly): ?AiTestRun {
            AiTemplate::query()->lockForUpdate()->findOrFail($template->id);

            $version = $this->rules->testedVersion($template);
            $caseIds = $template->testCases()
                ->when($group !== null, fn (Builder $query) => $query->where('group_name', $group))
                ->when($caseId !== null, fn (Builder $query) => $query->whereKey($caseId))
                ->when($failedOnly, fn (Builder $query) => $query->whereHas('result', fn (Builder $result) => $result->whereIn('status', AiTestResultStatus::needingAttention())))
                ->pluck('id');

            if ($version === null || $caseIds->isEmpty() || AiTestRun::query()->ofTemplate($template)->active()->exists()) {
                return null;
            }

            $this->closeStuckRuns($template);
            AiTestResult::query()->whereIn('ai_test_case_id', $caseIds)->delete();
            AiTestRun::query()->ofTemplate($template)->whereDoesntHave('results')->delete();

            $run = AiTestRun::query()->create([
                'ai_rule_version_id' => $version->id,
                'status' => AiTestRunStatus::Running,
                'started_by_user_id' => $admin->id,
                'started_at' => now(),
            ]);

            foreach ($caseIds as $id) {
                $result = $run->results()->create(['ai_test_case_id' => $id, 'status' => AiTestResultStatus::Queued]);
                RunAiTestCaseJob::dispatch($run->id, $result->id);
            }

            activity()
                ->performedOn($template)
                ->causedBy($admin)
                ->event('ai-test-run.started')
                ->withProperties(['ai_test_run_id' => $run->id, 'cases' => $caseIds->count()])
                ->log('AI test run started');

            return $run;
        });
    }

    /**
     * Runs that lost their worker: their open cases could not run.
     */
    private function closeStuckRuns(AiTemplate $template): void
    {
        $stuck = AiTestRun::query()->ofTemplate($template)->where('status', AiTestRunStatus::Running)->pluck('id');

        AiTestResult::query()
            ->whereIn('ai_test_run_id', $stuck)
            ->whereIn('status', AiTestResultStatus::open())
            ->update(['status' => AiTestResultStatus::CouldNotRun, 'reason' => __('The test stopped. Run it again.')]);
        AiTestRun::query()->whereIn('id', $stuck)->update(['status' => AiTestRunStatus::Finished, 'finished_at' => now()]);
    }
}
