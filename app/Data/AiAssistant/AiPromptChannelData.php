<?php

namespace App\Data\AiAssistant;

use Spatie\LaravelData\Data;

/**
 * The whole prompt a template gives on one chat channel. See docs/35-ai-assistant/08-ai-templates-admin.md#prompt-preview.
 */
class AiPromptChannelData extends Data
{
    /**
     * @param  list<AiPromptPartData>  $parts  In prompt order.
     * @param  list<string>  $missingToolRules  The rules left out here because this place lacks their tool, with why.
     */
    public function __construct(
        public string $value,
        public string $label,
        public array $parts,
        public array $missingToolRules,
    ) {}
}
