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
     * @param  string  $title  The section's name, such as "Where the chat is".
     * @param  string|null  $source  Who writes a section that is not the template's rules: "From code" or "Filled in by each property".
     * @param  bool  $fromCode  True for a part written in code; false for the template's rule lines.
     */
    public function __construct(
        public string $title,
        public ?string $source,
        public string $text,
        public bool $fromCode,
    ) {}
}
