<?php

namespace App\Services\AiAssistant;

use App\Data\AiAssistant\AiPromptPartData;
use App\Data\AiAssistant\AiPromptPlaceData;
use App\Data\AiAssistant\AiPromptRuleData;
use App\Data\AiAssistant\AiPromptToolData;
use App\Data\AiAssistant\AiTemplatePreviewData;
use App\Enums\AiPlace;
use App\Enums\AiRuleTrigger;
use App\Enums\AiTool;
use App\Models\AiTemplate;
use Illuminate\Support\Str;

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
     * @param  list<array{trigger: AiRuleTrigger, question: string, name: string, isLocked: bool, text: string, tools: list<AiTool>}>  $built
     */
    private function place(AiPlace $place, array $built): AiPromptPlaceData
    {
        $placeTools = $place->tools();
        $lines = [];
        $rules = [];
        $notes = [];

        foreach ($built as $rule) {
            $missing = array_values(array_filter($rule['tools'], fn (AiTool $tool): bool => ! in_array($tool, $placeTools, true)));
            $leftOut = $missing === [] ? null : __(':place has no :tool.', [
                'place' => $place->label(),
                'tool' => implode(', ', array_map(fn (AiTool $tool): string => $tool->label(), $missing)),
            ]);
            $rules[] = $this->rule($rule, $leftOut);

            if ($leftOut === null) {
                $lines[] = $rule['text'];
            } else {
                $notes[] = $rule['name'].': '.$leftOut;
            }
        }

        return new AiPromptPlaceData($place->value, $place->label(), $this->parts($place, $lines), $rules, $notes);
    }

    /**
     * One rule for the table. Its group and its name already say "When the guest {question}:", so the text starts after it.
     *
     * @param  array{trigger: AiRuleTrigger, question: string, name: string, isLocked: bool, text: string, tools: list<AiTool>}  $rule
     */
    private function rule(array $rule, ?string $leftOut): AiPromptRuleData
    {
        $isWhen = $rule['trigger'] === AiRuleTrigger::When;

        return new AiPromptRuleData(
            trigger: $rule['trigger']->value,
            name: $isWhen ? $rule['question'] : $rule['name'],
            isLocked: $rule['isLocked'],
            text: $isWhen ? Str::chopStart($rule['text'], 'When the guest '.$rule['question'].': ') : $rule['text'],
            tools: array_map(AiPromptToolData::fromEnum(...), $rule['tools']),
            leftOut: $leftOut,
        );
    }

    /**
     * The prompt in the order AssistantInstructions::for() joins it, with braces for a property's own values.
     *
     * @param  list<string>  $lines
     * @return list<AiPromptPartData>
     */
    private function parts(AiPlace $place, array $lines): array
    {
        $fromCode = __('From code');
        $fromProperty = __('Filled in by each property');

        return [
            new AiPromptPartData(__('Opening'), $fromCode, $this->instructions->opening(__('{the property\'s name}')), true),
            new AiPromptPartData(__('Rules'), null, $this->instructions->rulesSection($this->instructions->ruleList($lines)), false),
            new AiPromptPartData(__('Where the chat is'), $fromCode, $this->instructions->place($place), true),
            new AiPromptPartData(__('Property facts'), $fromProperty, $this->instructions->factsSection(__('{the property\'s facts: property, amenities, rooms, policies, FAQs and contacts}')), true),
            new AiPromptPartData(__('Language'), $fromCode, $this->instructions->languageSection(__('{the property\'s default language}')), true),
            new AiPromptPartData(__('Handover message'), $fromProperty, $this->instructions->handoverSection(__('{the property\'s handover message}')), true),
            new AiPromptPartData(__('Today'), $fromProperty, $this->instructions->todayHeading()."\n\n".__('{today\'s date at the property, with examples of dates given without a year}'), true),
        ];
    }
}
