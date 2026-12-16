<?php

namespace App\Services\AiAssistant;

use App\Enums\AiRuleTrigger;
use App\Enums\AiTool;
use App\Models\AiRule;
use App\Models\AiRuleBlock;
use App\Models\AiRuleConnection;
use App\Models\AiRuleVersion;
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
        $version = $this->testedVersion($template);
        [$built, $leftOut] = $version === null ? [[], []] : $this->build($version);

        return new AiTemplateRuleSet($template->liveVersion?->number, $version !== null && $version->number === null, $built, $leftOut);
    }

    /**
     * The version an admin previews and tests: the draft, or the live version when there is no draft.
     */
    public function testedVersion(AiTemplate $template): ?AiRuleVersion
    {
        return $template->versions()->draft()->first() ?? $template->loadMissing('liveVersion')->liveVersion;
    }

    /**
     * The rules of one version, in prompt order, without those that cannot be built yet.
     *
     * @return list<array{trigger: AiRuleTrigger, question: string, name: string, isLocked: bool, text: string, tools: list<AiTool>}>
     */
    public function forVersion(AiRuleVersion $version): array
    {
        return $this->build($version)[0];
    }

    /**
     * @return array{list<array{trigger: AiRuleTrigger, question: string, name: string, isLocked: bool, text: string, tools: list<AiTool>}>, list<string>}
     */
    private function build(AiRuleVersion $version): array
    {
        $version->load(['rules.blocks.needs', 'rules.connections']);
        $built = [];
        $leftOut = [];

        foreach ($this->lineBuilder->inPromptOrder($version->rules) as $rule) {
            try {
                $built[] = [
                    'trigger' => $rule->trigger,
                    'question' => trim((string) $rule->question),
                    'name' => $this->ruleName($rule),
                    'isLocked' => $rule->is_locked,
                    'text' => $this->lineBuilder->line($rule),
                    'tools' => $this->lineBuilder->tools($rule),
                ];
            } catch (LogicException) {
                $leftOut[] = $this->ruleName($rule);
            }
        }

        return [$built, $leftOut];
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
