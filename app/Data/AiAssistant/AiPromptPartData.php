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
     * @param  string|null  $source  "From code" or "Filled in by each property", or null for the template's rules.
     */
    public function __construct(
        public string $title,
        public ?string $source,
        public string $text,
    ) {}
}
