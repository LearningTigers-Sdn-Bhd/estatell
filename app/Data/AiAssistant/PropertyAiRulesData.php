<?php

namespace App\Data\AiAssistant;

use Spatie\LaravelData\Data;

/**
 * The AI rules tab of the admin property page: the rules the property's guests get, read only. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#property-page.
 */
class PropertyAiRulesData extends Data
{
    /**
     * @param  int|null  $liveNumber  The property's live version, or null when it has none and gets Default's rules.
     * @param  string|null  $templateName  The template the live version is based on.
     * @param  int|null  $templateNumber  The template version the live version is based on.
     * @param  list<AiRuleCanvasData>  $rules  In prompt order, each with its source.
     * @param  list<AiToolOptionData>  $tools  The guest tools, for the details a NEED block shows.
     */
    public function __construct(
        public ?int $liveNumber,
        public ?string $templateName,
        public ?int $templateNumber,
        public array $rules,
        public array $tools,
    ) {}
}
