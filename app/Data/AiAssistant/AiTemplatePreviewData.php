<?php

namespace App\Data\AiAssistant;

use Spatie\LaravelData\Data;

/**
 * The Prompt preview tab of one AI template. See docs/35-ai-assistant/08-ai-templates-admin.md#prompt-preview.
 */
class AiTemplatePreviewData extends Data
{
    /**
     * @param  int|null  $liveNumber  The version guests get, or null before the first publish.
     * @param  bool  $showsDraft  Whether the preview shows the draft rather than the live version.
     * @param  int  $ruleCount  The rules in the prompt.
     * @param  list<string>  $leftOutRules  The names of the rules that cannot be built yet.
     * @param  list<AiPromptPlaceData>  $places  Concierge lobby, Concierge stay and Chat API.
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?int $liveNumber,
        public bool $showsDraft,
        public int $ruleCount,
        public array $leftOutRules,
        public array $places,
    ) {}
}
