<?php

namespace App\Services\AiAssistant;

use App\Data\AiAssistant\AiPromptChannelData;
use App\Data\AiAssistant\AiPromptPartData;
use App\Data\AiAssistant\AiTemplatePreviewData;
use App\Enums\AiChannel;
use App\Enums\AiPlace;
use App\Enums\AiRuleBlockKind;
use App\Models\AiRule;
use App\Models\AiRuleBlock;
use App\Models\AiTemplate;
use LogicException;

/**
 * The Prompt preview tab: the whole prompt a template gives, per chat channel, built from the same code texts and the
 * same line builder as a guest's chat. See docs/35-ai-assistant/08-ai-templates-admin.md#prompt-preview.
 */
class AiTemplatePromptPreview
{
    public function __construct(
        private readonly AssistantInstructions $instructions,
        private readonly AiRuleLineBuilder $lineBuilder,
    ) {}

    public function forTemplate(AiTemplate $template): AiTemplatePreviewData
    {
        $live = $template->loadMissing('liveVersion')->liveVersion;
        $draft = $template->versions()->draft()->first();
        $version = $draft ?? $live;

        $version?->load(['rules.blocks', 'rules.connections']);

        $lines = [];
        $leftOut = [];

        foreach ($version === null ? [] : $version->rules->sortBy('position') as $rule) {
            try {
                $lines[] = $this->lineBuilder->line($rule);
            } catch (LogicException) {
                $leftOut[] = $this->ruleName($rule);
            }
        }

        return new AiTemplatePreviewData(
            id: $template->id,
            name: $template->name,
            liveNumber: $live?->number,
            showsDraft: $draft !== null,
            ruleCount: count($lines),
            leftOutRules: $leftOut,
            channels: array_map(
                fn (array $channel): AiPromptChannelData => new AiPromptChannelData($channel['value'], $channel['label'], $this->parts($channel['place'], $lines)),
                $this->channels(),
            ),
        );
    }

    /**
     * The picker's chat channels and the place each one answers from.
     *
     * @return list<array{value: string, label: string, place: AiPlace}>
     */
    private function channels(): array
    {
        return [
            ['value' => 'web-lobby', 'label' => __('Web chat (lobby)'), 'place' => AiPlace::ConciergeLobby],
            ['value' => 'web-stay', 'label' => __('Web chat (stay)'), 'place' => AiPlace::ConciergeStay],
            ...array_map(
                fn (AiChannel $channel): array => ['value' => $channel->value, 'label' => $channel->label(), 'place' => AiPlace::Api],
                AiChannel::cases(),
            ),
        ];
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

    private function ruleName(AiRule $rule): string
    {
        /** @var AiRuleBlock|null $start */
        $start = $rule->blocks->first(fn (AiRuleBlock $block): bool => in_array($block->kind, [AiRuleBlockKind::Always, AiRuleBlockKind::When], true))
            ?? $rule->blocks->first();

        return $start?->name ?? __('Rule :position', ['position' => $rule->position]);
    }
}
