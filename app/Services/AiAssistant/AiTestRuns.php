<?php

namespace App\Services\AiAssistant;

use App\Data\AiAssistant\AiTestChatData;
use App\Data\AiAssistant\AiTestChatLineData;
use App\Data\AiAssistant\AiTestChatRunData;
use App\Data\AiAssistant\AiTestResultData;
use App\Data\AiAssistant\AiTestRunData;
use App\Enums\AiPlace;
use App\Enums\AiTestResultStatus;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\AiTestCase;
use App\Models\AiTestResultLine;
use App\Models\AiTestRun;

/**
 * Reads the runs and results of a template's test cases. See docs/35-ai-assistant/08-ai-templates-admin.md#running.
 */
class AiTestRuns
{
    public function __construct(
        private readonly AiMonthlyCap $money,
        private readonly AiTemplateRules $rules,
    ) {}

    /**
     * The last run, or null before the first one.
     */
    public function latest(AiTemplate $template): ?AiTestRunData
    {
        $run = AiTestRun::query()
            ->ofTemplate($template)
            ->withCount(['results as total', 'results as open' => fn ($query) => $query->whereIn('status', AiTestResultStatus::open())])
            ->latest('id')
            ->first();

        if ($run === null) {
            return null;
        }

        $total = (int) $run->getAttribute('total');

        return new AiTestRunData(
            isRunning: $run->isActive(),
            done: $total - (int) $run->getAttribute('open'),
            total: $total,
            finishedAt: $run->isActive() ? null : ($run->finished_at ?? $run->updated_at)?->toIso8601String(),
            cost: (string) $this->money->toDollars($run->cost_micros),
        );
    }

    /**
     * The last result of a case, or null until it has run. `$tested` is the version a run would test now. Needs
     * `result.run` loaded.
     */
    public function resultOf(AiTestCase $case, ?AiRuleVersion $tested): ?AiTestResultData
    {
        return $case->result === null ? null : AiTestResultData::fromModel($case->result, $this->isOutdated($case, $case->result->run, $tested));
    }

    /**
     * What the publish confirm says about the test cases. It never blocks a publish. A case that could not run counts as
     * not run.
     *
     * @return list<string>
     */
    public function publishWarnings(AiTemplate $template, AiRuleVersion $draft): array
    {
        $results = $template->testCases()->with('result.run')->get()->map(fn (AiTestCase $case): ?AiTestResultData => $this->resultOf($case, $draft));
        $failed = $results->filter(fn (?AiTestResultData $result): bool => $result !== null && ! $result->isOutdated && $result->badge->value === AiTestResultStatus::Failed->value)->count();
        $notRun = $results->filter(fn (?AiTestResultData $result): bool => $result === null || $result->isOutdated || $result->badge->value === AiTestResultStatus::CouldNotRun->value)->count();

        return array_values(array_filter([
            $results->contains(fn (?AiTestResultData $result): bool => $result !== null && $result->isOpen) ? __('Tests are still running.') : null,
            $failed === 0 ? null : trans_choice('{1} 1 test case failed on its last run.|[2,*] :count test cases failed on their last run.', $failed),
            $notRun === 0 ? null : trans_choice('{1} 1 test case has not run since your last changes.|[2,*] :count test cases have not run since your last changes.', $notRun),
        ]));
    }

    /**
     * What a case did on its last run, play by play, or null when it has no finished result.
     */
    public function chat(AiTemplate $template, AiTestCase $case): ?AiTestChatData
    {
        $case->load(['result.run', 'result.lines']);
        $result = $this->resultOf($case, $this->rules->testedVersion($template));

        if ($case->result === null || $result === null || $result->isOpen) {
            return null;
        }

        $attempts = $case->result->lines->groupBy('attempt');
        $runs = [];

        foreach ($attempts as $number => $lines) {
            $couldNotRun = $case->result->status === AiTestResultStatus::CouldNotRun && $number === $attempts->keys()->last();
            $runs[] = new AiTestChatRunData(
                number: (int) $number,
                passed: $couldNotRun ? null : ! $lines->contains(fn (AiTestResultLine $line): bool => $line->passed === false),
                lines: array_values($lines->map(fn (AiTestResultLine $line): AiTestChatLineData => AiTestChatLineData::fromModel($line))->all()),
            );
        }

        return new AiTestChatData(
            name: $case->name,
            place: $case->place->testLabel(),
            isPlainText: $case->place === AiPlace::Api,
            ranAt: $case->result->run->started_at->toIso8601String(),
            result: $result,
            runs: $runs,
        );
    }

    /**
     * Whether the case ran on other rules or other messages than it would now.
     */
    private function isOutdated(AiTestCase $case, AiTestRun $run, ?AiRuleVersion $tested): bool
    {
        return $run->ai_rule_version_id !== $tested?->id
            || $tested->updated_at?->greaterThan($run->started_at) === true
            || $case->updated_at?->greaterThan($run->started_at) === true;
    }
}
