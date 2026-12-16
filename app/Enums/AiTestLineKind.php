<?php

namespace App\Enums;

/**
 * One line of a test case's chat as it ran. Only a Check has `passed`. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#data-model.
 */
enum AiTestLineKind: string
{
    case Guest = 'guest';
    case Tool = 'tool';
    case Reply = 'reply';
    case Check = 'check';
}
