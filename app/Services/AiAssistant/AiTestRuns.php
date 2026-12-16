<?php

namespace App\Services\AiAssistant;

use App\Data\AiAssistant\AiTestRunData;
use App\Enums\AiTestResultStatus;
use App\Models\AiTemplate;
use App\Models\AiTestRun;

/**
 * Reads the runs of a template's test cases. See docs/35-ai-assistant/08-ai-templates-admin.md#running.
 */
class AiTestRuns
{
    public function __construct(private readonly AiMonthlyCap $money) {}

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
}
