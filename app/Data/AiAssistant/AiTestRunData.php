<?php

namespace App\Data\AiAssistant;

use Spatie\LaravelData\Data;

/**
 * The last run of a template's test cases. `done` and `total` count the cases of that run only, as a run may be one
 * group. See docs/35-ai-assistant/08-ai-templates-admin.md#test-cases-tab.
 */
class AiTestRunData extends Data
{
    /**
     * @param  string|null  $finishedAt  ISO time, or null while it runs.
     * @param  string  $cost  US dollars with 2 decimals.
     */
    public function __construct(
        public bool $isRunning,
        public int $done,
        public int $total,
        public ?string $finishedAt,
        public string $cost,
    ) {}
}
