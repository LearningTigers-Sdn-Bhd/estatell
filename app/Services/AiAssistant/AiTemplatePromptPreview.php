<?php

namespace App\Services\AiAssistant;

use App\Data\AiAssistant\AiPromptChannelData;
use App\Data\AiAssistant\AiPromptPartData;
use App\Data\AiAssistant\AiTemplatePreviewData;
use App\Enums\AiChannel;
use App\Enums\AiPlace;
use App\Enums\AiRuleTrigger;
use App\Enums\AiTool;
use App\Models\AiRule;
use App\Models\AiRuleBlock;
use App\Models\AiRuleConnection;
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

        $version?->load(['rules.blocks.needs', 'rules.connections']);

        $built = [];
        $leftOut = [];

        foreach ($version === null ? [] : $this->lineBuilder->inPromptOrder($version->rules) as $rule) {
            try {
                $built[] = ['name' => $this->ruleName($rule), 'text' => $this->lineBuilder->line($rule), 'tools' => $this->lineBuilder->tools($rule)];
            } catch (LogicException) {
                $leftOut[] = $this->ruleName($rule);
            }
        }

        return new AiTemplatePreviewData(
            id: $template->id,
            name: $template->name,
            liveNumber: $live?->number,
            showsDraft: $draft !== null,
            ruleCount: count($built),
            leftOutRules: $leftOut,
            channels: array_map(fn (array $channel): AiPromptChannelData => $this->channel($channel, $built), $this->channels()),
        );
    }

    /**
     * The prompt on one chat channel. A rule that calls a tool the channel's place does not have is left out, with a
     * note, as a guest chat leaves it out. A template has no property, so only the place's tools count, not the scopes.
     *
     * @param  array{value: string, label: string, place: AiPlace}  $channel
     * @param  list<array{name: string, text: string, tools: list<AiTool>}>  $built
     */
    private function channel(array $channel, array $built): AiPromptChannelData
    {
        $placeTools = $channel['place']->tools();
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
                'place' => $channel['place']->label(),
                'tool' => implode(', ', array_map(fn (AiTool $tool): string => $tool->label(), $missing)),
            ]);
        }

        return new AiPromptChannelData($channel['value'], $channel['label'], $this->parts($channel['place'], $lines), $notes);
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

    /**
     * The question of a When rule, else the name of the rule's first block.
     */
    private function ruleName(AiRule $rule): string
    {
        $question = trim((string) $rule->question);

        if ($rule->trigger === AiRuleTrigger::When && $question !== '') {
            return __('When the guest :question', ['question' => $question]);
        }

        $start = $rule->connections->first(fn (AiRuleConnection $connection): bool => $connection->from_block_id === null);
        /** @var AiRuleBlock|null $first */
        $first = $rule->blocks->firstWhere('id', $start?->to_block_id) ?? $rule->blocks->first();

        return $first->name ?? __('Rule :position', ['position' => $rule->position]);
    }
}
