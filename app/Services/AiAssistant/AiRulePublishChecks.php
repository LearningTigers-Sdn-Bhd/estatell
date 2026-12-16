<?php

namespace App\Services\AiAssistant;

use App\Enums\AiRuleBlockKind;
use App\Enums\AiRuleTrigger;
use App\Models\AiRule;
use App\Models\AiRuleBlock;
use App\Models\AiRuleConnection;
use App\Models\AiRuleVersion;
use LogicException;

/**
 * The checks a template version must pass before it is published. A draft may be saved with these problems; only
 * Publish is refused. See docs/35-ai-assistant/08-ai-templates-admin.md#publish-checks.
 */
class AiRulePublishChecks
{
    public function __construct(private readonly AiRuleLineBuilder $lineBuilder) {}

    /**
     * Each problem's message, keyed `rule_{id}` for a problem of the rule itself and `block_{id}` for one of a block, in
     * rule and block order. Empty when the version can be published.
     *
     * @return array<string, string>
     */
    public function problems(AiRuleVersion $version): array
    {
        $version->loadMissing(['rules.blocks.needs', 'rules.connections']);

        $problems = [];

        foreach ($version->rules as $rule) {
            $problems += $this->ruleProblems($rule);
        }

        return $problems;
    }

    /**
     * @return array<string, string>
     */
    private function ruleProblems(AiRule $rule): array
    {
        $problems = [];
        $label = $rule->trigger === AiRuleTrigger::When && trim((string) $rule->question) !== ''
            ? trim((string) $rule->question)
            : null;

        if ($rule->trigger === AiRuleTrigger::When && $label === null) {
            $problems["rule_{$rule->id}"] = __('A When rule has no question. Fill in "When the guest…".');
        }

        $start = $rule->connections->first(fn (AiRuleConnection $connection): bool => $connection->from_block_id === null);

        if (! isset($problems["rule_{$rule->id}"]) && $start === null) {
            $problems["rule_{$rule->id}"] = __('":name" has no next step. Connect it to a block.', ['name' => $label ?? __('New rule')]);
        }

        /** @var array<int, array<string, int>> $exits */
        $exits = [];
        /** @var array<int, true> $hasArrowIn */
        $hasArrowIn = [];

        foreach ($rule->connections as $connection) {
            if ($connection->from_block_id !== null) {
                $exits[$connection->from_block_id][$connection->exit] = $connection->to_block_id;
            }

            $hasArrowIn[$connection->to_block_id] = true;
        }

        $blocks = $rule->blocks->keyBy('id');

        foreach ($rule->blocks as $block) {
            $next = $blocks->get($exits[$block->id]['next'] ?? 0);
            $problem = $this->blockProblem($block, $exits[$block->id] ?? [], isset($hasArrowIn[$block->id]), $next);

            if ($problem !== null) {
                $problems["block_{$block->id}"] = $problem;
            }
        }

        foreach ($rule->blocks as $block) {
            if (! isset($problems["block_{$block->id}"]) && $this->leadsBackToItself($block->id, $exits)) {
                $problems["block_{$block->id}"] = __('":name" leads back to itself. Remove one of the arrows.', ['name' => $block->name]);
            }
        }

        return $problems === [] ? $this->lineProblem($rule) : $problems;
    }

    /**
     * Builds the rule's line, so a flow the builder cannot turn into one is never published.
     *
     * @return array<string, string>
     */
    private function lineProblem(AiRule $rule): array
    {
        try {
            $this->lineBuilder->line($rule);
        } catch (AiRuleFlowProblem $problem) {
            return [$problem->block === null ? "rule_{$rule->id}" : "block_{$problem->block->id}" => $problem->problem];
        } catch (LogicException $exception) {
            report($exception);

            return ["rule_{$rule->id}" => __('This rule cannot become a prompt line. Check its blocks and arrows.')];
        }

        return [];
    }

    /**
     * @param  array<string, int>  $exits
     */
    private function blockProblem(AiRuleBlock $block, array $exits, bool $hasArrowIn, ?AiRuleBlock $next): ?string
    {
        $name = ['name' => $block->name];

        if (! $hasArrowIn) {
            return __('":name" is not connected. Connect it or delete it.', $name);
        }

        $field = $this->wordingField($block->kind);

        if ($field !== null && trim((string) $block->wording) === '') {
            return __('":name" has no text. Fill in ":field".', [...$name, 'field' => $field]);
        }

        if ($block->kind === AiRuleBlockKind::Tool && $block->tool === null) {
            return __('Choose a tool for ":name".', $name);
        }

        if ($block->kind === AiRuleBlockKind::Need && $this->lineBuilder->needDetails($block, $next) === []) {
            return __('":name" has nothing to ask. Add a detail or delete it.', $name);
        }

        if ($block->kind === AiRuleBlockKind::If && ! isset($exits['yes'])) {
            return __('":name" has no Yes step. Connect Yes to a block.', $name);
        }

        return null;
    }

    /**
     * The label of the block's text field, or null for a block without one.
     */
    private function wordingField(AiRuleBlockKind $kind): ?string
    {
        return match ($kind) {
            AiRuleBlockKind::If => __('Only if…'),
            AiRuleBlockKind::Step => __('The AI should…'),
            default => null,
        };
    }

    /**
     * Whether following the arrows from a block can reach it again.
     *
     * @param  array<int, array<string, int>>  $exits
     */
    private function leadsBackToItself(int $blockId, array $exits): bool
    {
        $seen = [];
        $queue = array_values($exits[$blockId] ?? []);

        while ($queue !== []) {
            $next = array_shift($queue);

            if ($next === $blockId) {
                return true;
            }

            if (isset($seen[$next])) {
                continue;
            }

            $seen[$next] = true;
            array_push($queue, ...array_values($exits[$next] ?? []));
        }

        return false;
    }
}
