<?php

namespace App\Data\AiAssistant;

use Spatie\LaravelData\Data;

/**
 * One part of the prompt on the Prompt preview tab, word for word. Text in braces stands for a property's own value.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#prompt-preview.
 */
class AiPromptPartData extends Data
{
    /**
     * @param  bool  $fromCode  True for a part written in code; false for the template's rule lines.
     */
    public function __construct(
        public string $text,
        public bool $fromCode,
    ) {}
}
