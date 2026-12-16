<?php

namespace App\Jobs;

use App\Actions\AiAssistant\RunAiTestCase;
use App\Actions\AiAssistant\SaveAiTestResult;
use App\Enums\AiTestResultStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Runs one AI test case of the admin, on its own queue so a run never delays a hotel's jobs. It is not retried: a case
 * that breaks or takes too long is saved as Could not run. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#running.
 */
class RunAiTestCaseJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const string QUEUE = 'ai-tests';

    public int $tries = 1;

    /** Up to 3 plays of several messages. Below the 660 seconds of `retry_after` in config/queue.php. */
    public int $timeout = 600;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $runId, public readonly int $resultId)
    {
        $this->onQueue(self::QUEUE);
        $this->afterCommit();
    }

    public function handle(RunAiTestCase $run): void
    {
        $run($this->runId, $this->resultId);
    }

    public function failed(): void
    {
        app(SaveAiTestResult::class)($this->runId, $this->resultId, AiTestResultStatus::CouldNotRun);
    }
}
