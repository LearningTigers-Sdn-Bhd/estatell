<?php

namespace App\Enums;

/**
 * What starts a rule: ALWAYS for every reply, or WHEN for one kind of guest question. A trigger is drawn on the canvas
 * from the rules; it is not a block. See docs/35-ai-assistant/07-ai-templates.md#triggers.
 */
enum AiRuleTrigger: string
{
    case Always = 'always';
    case When = 'when';

    public function label(): string
    {
        return match ($this) {
            self::Always => __('Always'),
            self::When => __('When'),
        };
    }
}
