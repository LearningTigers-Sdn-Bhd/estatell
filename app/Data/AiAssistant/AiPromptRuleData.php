<?php

namespace App\Data\AiAssistant;

use Spatie\LaravelData\Data;

/**
 * One rule on the Prompt preview tab. See docs/35-ai-assistant/08-ai-templates-admin.md#prompt-preview.
 */
class AiPromptRuleData extends Data
{
    /**
     * @param  string  $trigger  An AiRuleTrigger value: the group the rule is in.
     * @param  string  $name  The question of a When rule, else the name of the rule's first block.
     * @param  string  $text  The line the AI reads, without the "When the guest {question}:" its group and name say.
     * @param  list<AiPromptToolData>  $tools  The tools the rule calls.
     * @param  string|null  $leftOut  Why the place does not get this rule, or null when it does.
     */
    public function __construct(
        public string $trigger,
        public string $name,
        public bool $isLocked,
        public string $text,
        public array $tools,
        public ?string $leftOut,
    ) {}
}
