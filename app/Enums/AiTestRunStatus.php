<?php

namespace App\Enums;

/**
 * Whether a run of AI test cases still has cases to do. See docs/35-ai-assistant/08-ai-templates-admin.md#running.
 */
enum AiTestRunStatus: string
{
    case Running = 'running';
    case Finished = 'finished';
}
