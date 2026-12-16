<?php

namespace App\Services\AiAssistant;

use App\Enums\AiRuleTrigger;
use App\Models\AiRule;
use App\Models\AiRuleBlock;
use App\Models\AiRuleConnection;
use App\Models\AiTemplate;
use LogicException;

/**
 * Builds a template's rule lines in memory, for the Prompt preview and the test chat. Nothing is stored in
 * `ai_rule_lines`, so no guest gets them. See docs/35-ai-assistant/08-ai-templates-admin.md#test-hotel.
 */
class AiTemplateRules
{
    public function __construct(private readonly AiRuleLineBuilder $lineBuilder) {}

    public function forTemplate(AiTemplate $template): AiTemplateRuleSet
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

        return new AiTemplateRuleSet($live?->number, $draft !== null, $built, $leftOut);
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
