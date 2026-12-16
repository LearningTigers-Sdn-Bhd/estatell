<?php

namespace App\Services\AiAssistant;

use App\Data\AiAssistant\AiPromptPartData;
use App\Data\AiAssistant\AiPromptPlaceData;
use App\Data\AiAssistant\AiTemplatePreviewData;
use App\Enums\AiPlace;
use App\Enums\AiTool;
use App\Models\AiTemplate;

/**
 * The Prompt preview tab: the whole prompt a template gives, per place, built from the same code texts and the
 * same line builder as a guest's chat. See docs/35-ai-assistant/08-ai-templates-admin.md#prompt-preview.
 */
class AiTemplatePromptPreview
{
    public function __construct(
        private readonly AssistantInstructions $instructions,
        private readonly AiTemplateRules $templateRules,
    ) {}

    public function forTemplate(AiTemplate $template): AiTemplatePreviewData
    {
        $rules = $this->templateRules->forTemplate($template);

        return new AiTemplatePreviewData(
            id: $template->id,
            name: $template->name,
            liveNumber: $rules->liveNumber,
            showsDraft: $rules->isDraft,
            ruleCount: count($rules->rules),
            leftOutRules: $rules->leftOut,
            places: array_map(fn (AiPlace $place): AiPromptPlaceData => $this->place($place, $rules->rules), AiPlace::templatePlaces()),
        );
    }

    /**
     * The prompt in one place. A rule that calls a tool the place does not have is left out, with a note, as a guest
     * chat leaves it out. A template has no property, so only the place's tools count, not the scopes.
     *
     * @param  list<array{name: string, text: string, tools: list<AiTool>}>  $built
     */
    private function place(AiPlace $place, array $built): AiPromptPlaceData
    {
        $placeTools = $place->tools();
        $lines = [];
        $notes = [];

        foreach ($built as $rule) {
            $missing = array_values(array_filter($rule['tools'], fn (AiTool $tool): bool => ! in_array($tool, $placeTools, true)));

            if ($missing === []) {
                $lines[] = $rule['text'];

                continue;
            }

            $notes[] = __(':rule: :place has no :tool.', [
                'rule' => $rule['name'],
                'place' => $place->label(),
                'tool' => implode(', ', array_map(fn (AiTool $tool): string => $tool->label(), $missing)),
            ]);
        }

        return new AiPromptPlaceData($place->value, $place->label(), $this->parts($place, $lines), $notes);
    }

    /**
     * The prompt in the order AssistantInstructions::for() joins it, with braces for a property's own values.
     *
     * @param  list<string>  $lines
     * @return list<AiPromptPartData>
     */
    private function parts(AiPlace $place, array $lines): array
    {
        return [
            new AiPromptPartData($this->instructions->opening(__('{the property\'s name}')), true),
            new AiPromptPartData($this->instructions->rulesSection($this->instructions->ruleList($lines)), false),
            new AiPromptPartData($this->instructions->place($place), true),
            new AiPromptPartData($this->instructions->factsSection(__('{the property\'s facts: property, amenities, rooms, policies, FAQs and contacts}')), true),
            new AiPromptPartData($this->instructions->languageSection(__('{the property\'s default language}')), true),
            new AiPromptPartData($this->instructions->handoverSection(__('{the property\'s handover message}')), true),
            new AiPromptPartData($this->instructions->todayHeading()."\n\n".__('{today\'s date at the property, with examples of dates given without a year}'), true),
        ];
    }
}
