<?php

namespace App\Services\AiAssistant;

use App\Enums\AiRuleBlockKind;
use App\Enums\AiRuleTrigger;
use App\Enums\AiTool;
use App\Models\AiRule;
use App\Models\AiRuleBlock;
use App\Models\AiRuleBlockNeed;
use App\Models\AiRuleConnection;
use Illuminate\Database\Eloquent\Collection;
use LogicException;

/**
 * One rule as the canvas sends it: its trigger and question, blocks named by `ref` (an id, or a new name) and arrows
 * between refs. The start arrow has no `from` and the exit `start`. Says what is wrong with its shape, and builds an
 * unsaved rule for the line preview. The publish checks are not run here. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#editing-and-saving.
 *
 * @phpstan-type BlockInput array{ref: string, kind: string, name: string, wording?: string|null, tool?: string|null, needs?: list<string|null>|null, x: int, y: int}
 * @phpstan-type ArrowInput array{from: string|null, exit: string, to: string}
 * @phpstan-type RuleInput array{key?: string, trigger: string, question?: string|null, is_locked?: bool, blocks: list<BlockInput>, arrows?: list<ArrowInput>}
 * @phpstan-type SavedRuleInput array{key: string, trigger: string, question?: string|null, is_locked: bool, blocks: list<BlockInput>, arrows: list<ArrowInput>}
 */
class AiRuleInput
{
    public function __construct(private readonly AiRuleLineBuilder $lineBuilder) {}

    /**
     * "The AI will read" while typing: the line of a rule as it is on the canvas, or null when its shape is wrong or its
     * flow cannot be built yet. Nothing is saved. Templates and properties share it.
     *
     * @param  RuleInput  $rule
     */
    public function previewLine(array $rule): ?string
    {
        if ($this->problems($rule) !== []) {
            return null;
        }

        try {
            return $this->lineBuilder->line($this->toRule($rule));
        } catch (LogicException) {
            return null;
        }
    }

    /**
     * What is wrong with the shape of a rule, as plain messages. Empty when the rule can be saved.
     *
     * @param  RuleInput  $rule
     * @return list<string>
     */
    public function problems(array $rule): array
    {
        $blocks = collect($rule['blocks'])->keyBy(fn (array $block): string => (string) $block['ref']);
        $arrows = $rule['arrows'] ?? [];
        $problems = [];

        if ($blocks->count() !== count($rule['blocks'])) {
            return [__('A block is listed twice. Reload the page and try again.')];
        }

        $exitsTaken = [];
        $arrowsIn = [];
        $startArrows = 0;

        foreach ($arrows as $arrow) {
            $to = $blocks->get((string) $arrow['to']);

            if (($arrow['from'] ?? null) === null) {
                $startArrows++;

                if ($arrow['exit'] !== 'start' || $to === null) {
                    $problems[] = __('The rule\'s first arrow must point to a block of the same rule.');

                    continue;
                }

                $arrowsIn[$arrow['to']] = ($arrowsIn[$arrow['to']] ?? 0) + 1;

                continue;
            }

            $from = $blocks->get((string) $arrow['from']);

            if ($from === null || $to === null) {
                $problems[] = __('An arrow points to a block of another rule. Arrows stay inside one rule.');

                continue;
            }

            $allowed = $this->exits($from);

            if (! in_array($arrow['exit'], $allowed, true)) {
                $problems[] = __('":name" has no :exit exit.', ['name' => $from['name'], 'exit' => $arrow['exit']]);
            }

            $exitKey = $arrow['from'].'|'.$arrow['exit'];

            if (isset($exitsTaken[$exitKey])) {
                $problems[] = __('":name" has two arrows on one exit.', ['name' => $from['name']]);
            }

            $exitsTaken[$exitKey] = true;

            $arrowsIn[$arrow['to']] = ($arrowsIn[$arrow['to']] ?? 0) + 1;
        }

        if ($startArrows > 1) {
            $problems[] = __('This rule has two first blocks. Keep one arrow from its trigger.');
        }

        foreach ($arrowsIn as $ref => $count) {
            $to = $blocks->get((string) $ref);

            if ($count > 1 && $to !== null && AiRuleBlockKind::from($to['kind']) !== AiRuleBlockKind::Merge) {
                $problems[] = __('":name" takes one arrow in. Add a Merge in front of it.', ['name' => $to['name']]);
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * The exits a block may use: a TOOL's come from its tool once one is picked, the others from the block kind.
     *
     * @param  BlockInput  $block
     * @return list<string>
     */
    private function exits(array $block): array
    {
        $kind = AiRuleBlockKind::from($block['kind']);

        if ($kind === AiRuleBlockKind::Tool && isset($block['tool'])) {
            return AiTool::from($block['tool'])->exits();
        }

        return $kind->exits();
    }

    /**
     * The admin's own NEED details of a block, without empty rows, numbered from 1. See
     * docs/35-ai-assistant/07-ai-templates.md#need-block.
     *
     * @param  BlockInput  $block
     * @return list<array{position: int, wording: string}>
     */
    public function needs(array $block): array
    {
        if (AiRuleBlockKind::from($block['kind']) !== AiRuleBlockKind::Need) {
            return [];
        }

        $details = array_values(array_filter(
            array_map(fn (?string $wording): string => trim((string) $wording), $block['needs'] ?? []),
            fn (string $wording): bool => $wording !== '',
        ));

        return array_map(fn (string $wording, int $index): array => ['position' => $index + 1, 'wording' => $wording], $details, array_keys($details));
    }

    /**
     * An unsaved rule with its blocks and arrows, for `AiRuleLineBuilder::line()`. Refs become ids 1, 2, 3 and so on.
     *
     * @param  RuleInput  $rule
     */
    public function toRule(array $rule): AiRule
    {
        /** @var array<string, int> $ids */
        $ids = [];
        $blocks = new Collection;

        foreach ($rule['blocks'] as $index => $input) {
            $ids[(string) $input['ref']] = $index + 1;
            $block = (new AiRuleBlock)->forceFill([
                'id' => $index + 1,
                'kind' => AiRuleBlockKind::from($input['kind']),
                'name' => $input['name'],
                'wording' => $input['wording'] ?? null,
                'tool' => isset($input['tool']) ? AiTool::from($input['tool']) : null,
                'x' => $input['x'],
                'y' => $input['y'],
            ]);
            $block->setRelation('needs', new Collection(array_map(
                fn (array $need): AiRuleBlockNeed => (new AiRuleBlockNeed)->forceFill($need),
                $this->needs($input),
            )));
            $blocks->push($block);
        }

        $connections = new Collection;

        foreach ($rule['arrows'] ?? [] as $index => $arrow) {
            $connections->push((new AiRuleConnection)->forceFill([
                'id' => $index + 1,
                'from_block_id' => ($arrow['from'] ?? null) === null ? null : ($ids[(string) $arrow['from']] ?? 0),
                'exit' => $arrow['exit'],
                'to_block_id' => $ids[(string) $arrow['to']] ?? 0,
            ]));
        }

        $model = (new AiRule)->forceFill([
            'key' => $rule['key'] ?? 'preview',
            'trigger' => AiRuleTrigger::from($rule['trigger']),
            'question' => $rule['question'] ?? null,
            'is_locked' => (bool) ($rule['is_locked'] ?? false),
        ]);
        $model->setRelation('blocks', $blocks);
        $model->setRelation('connections', $connections);

        return $model;
    }
}
