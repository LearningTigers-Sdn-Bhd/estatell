<?php

namespace App\Data\AiAssistant;

use App\Data\Shared\BadgeData;
use App\Enums\AiTestResultStatus;
use App\Models\AiTestResult;
use Spatie\LaravelData\Data;

/**
 * How one test case went on its last run. See docs/35-ai-assistant/08-ai-templates-admin.md#test-cases-tab.
 */
class AiTestResultData extends Data
{
    /**
     * @param  bool  $isOpen  Whether the case still waits or runs.
     * @param  bool  $needsAttention  Whether it failed or could not run, also when that result is old.
     * @param  bool  $isOutdated  Whether the rules or the case were saved after it ran.
     */
    public function __construct(
        public BadgeData $badge,
        public bool $isOpen,
        public bool $needsAttention,
        public bool $isOutdated,
        public ?string $reason,
    ) {}

    /**
     * Needs `run` loaded. An open case of a run that lost its worker could not run.
     */
    public static function fromModel(AiTestResult $result, bool $isOutdated): self
    {
        $isStuck = in_array($result->status, AiTestResultStatus::open(), true) && ! $result->run->isActive();
        $status = $isStuck ? AiTestResultStatus::CouldNotRun : $result->status;
        $label = $status === AiTestResultStatus::Passed && $result->runs_total > 1
            ? __('Passed :passed of :total', ['passed' => $result->runs_passed, 'total' => $result->runs_total])
            : $status->label();

        return new self(
            badge: new BadgeData($status->value, $label, $status->tone()),
            isOpen: in_array($status, AiTestResultStatus::open(), true),
            needsAttention: in_array($status, AiTestResultStatus::needingAttention(), true),
            isOutdated: $isOutdated && ($isStuck || ! in_array($status, AiTestResultStatus::open(), true)),
            reason: $isStuck ? __('The test stopped. Run it again.') : $result->reason,
        );
    }
}
