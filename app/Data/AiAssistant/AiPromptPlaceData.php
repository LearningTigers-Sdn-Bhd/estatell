<?php

namespace App\Data\AiAssistant;

use Spatie\LaravelData\Data;

/**
 * The whole prompt a template gives in one place. See docs/35-ai-assistant/08-ai-templates-admin.md#prompt-preview.
 */
class AiPromptPlaceData extends Data
{
    /**
     * @param  list<AiPromptPartData>  $parts  In prompt order.
     * @param  list<AiPromptRuleData>  $rules  In prompt order, with the rules left out here.
     */
    public function __construct(
        public string $value,
        public string $label,
        public array $parts,
        public array $rules,
    ) {}
}
