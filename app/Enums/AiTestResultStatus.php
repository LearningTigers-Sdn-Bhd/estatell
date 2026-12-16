<?php

namespace App\Enums;

/**
 * How the last run of an AI test case went. CouldNotRun is not the rules' fault: the AI did not answer, or the job broke.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#running.
 */
enum AiTestResultStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Passed = 'passed';
    case Failed = 'failed';
    case CouldNotRun = 'could-not-run';

    public function label(): string
    {
        return match ($this) {
            self::Queued => __('Waiting'),
            self::Running => __('Running'),
            self::Passed => __('Passed'),
            self::Failed => __('Failed'),
            self::CouldNotRun => __('Could not run'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Queued => Tone::Neutral,
            self::Running => Tone::Info,
            self::Passed => Tone::Success,
            self::Failed => Tone::Danger,
            self::CouldNotRun => Tone::Warning,
        };
    }

    /**
     * The statuses of a case that is still to finish.
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Queued, self::Running];
    }

    /**
     * The statuses that Run failed runs again.
     *
     * @return list<self>
     */
    public static function needingAttention(): array
    {
        return [self::Failed, self::CouldNotRun];
    }
}
