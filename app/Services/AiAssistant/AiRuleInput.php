<?php

namespace App\Services\AiAssistant;

use App\Enums\AiRuleBlockKind;
use App\Enums\AiTool;
use App\Models\AiRule;
use App\Models\AiRuleBlock;
use App\Models\AiRuleConnection;
use Illuminate\Database\Eloquent\Collection;

/**
 * One rule as the canvas sends it: blocks named by `ref` (an id, or a new name) and arrows between refs. Says what is
 * wrong with its shape, and builds an unsaved rule for the line preview. The publish checks are not run here. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#editing-and-saving.
 *
 * @phpstan-type BlockInput array{ref: string, kind: string, name: string, wording?: string|null, tool?: string|null, x: int, y: int}
 * @phpstan-type ArrowInput array{from: string, exit: string, to: string}
 * @phpstan-type RuleInput array{key?: string, is_locked?: bool, blocks: list<BlockInput>, arrows?: list<ArrowInput>}
 * @phpstan-type SavedRuleInput array{key: string, is_locked: bool, blocks: list<BlockInput>, arrows: list<ArrowInput>}
 */
class AiRuleInput
{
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

        $starts = $blocks->filter(fn (array $block): bool => AiRuleBlockKind::from($block['kind'])->startsRule());

        if ($starts->count() !== 1) {
            $problems[] = $starts->isEmpty()
                ? __('Each rule needs one Always or When block.')
                : __('":first" and ":second" are in the same rule. Each rule starts with one Always or When block.', ['first' => $starts->first()['name'], 'second' => $starts->skip(1)->first()['name']]);
        }

        $exitsTaken = [];
        $arrowsIn = [];

        foreach ($arrows as $arrow) {
            $from = $blocks->get((string) $arrow['from']);
            $to = $blocks->get((string) $arrow['to']);

            if ($from === null || $to === null) {
                $problems[] = __('An arrow points to a block of another rule. Arrows stay inside one rule.');

                continue;
            }

            $allowed = AiRuleBlockKind::from($from['kind'])->exits();

            if ($allowed !== null && ! in_array($arrow['exit'], $allowed, true)) {
                $problems[] = __('":name" has no :exit exit.', ['name' => $from['name'], 'exit' => $arrow['exit']]);
            }

            $exitKey = $arrow['from'].'|'.$arrow['exit'];

            if (isset($exitsTaken[$exitKey])) {
                $problems[] = __('":name" has two arrows on one exit.', ['name' => $from['name']]);
            }

            $exitsTaken[$exitKey] = true;

            if (AiRuleBlockKind::from($to['kind'])->startsRule()) {
                $problems[] = __('":name" starts a rule, so no arrow can point to it.', ['name' => $to['name']]);
            }

            $arrowsIn[$arrow['to']] = ($arrowsIn[$arrow['to']] ?? 0) + 1;

            if ($arrowsIn[$arrow['to']] === 2 && AiRuleBlockKind::from($to['kind']) !== AiRuleBlockKind::Merge) {
                $problems[] = __('":name" takes one arrow in. Add a Merge in front of it.', ['name' => $to['name']]);
            }
        }

        return array_values(array_unique($problems));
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
            $blocks->push((new AiRuleBlock)->forceFill([
                'id' => $index + 1,
                'kind' => AiRuleBlockKind::from($input['kind']),
                'name' => $input['name'],
                'wording' => $input['wording'] ?? null,
                'tool' => isset($input['tool']) ? AiTool::from($input['tool']) : null,
                'x' => $input['x'],
                'y' => $input['y'],
            ]));
        }

        $connections = new Collection;

        foreach ($rule['arrows'] ?? [] as $index => $arrow) {
            $connections->push((new AiRuleConnection)->forceFill([
                'id' => $index + 1,
                'from_block_id' => $ids[(string) $arrow['from']] ?? 0,
                'exit' => $arrow['exit'],
                'to_block_id' => $ids[(string) $arrow['to']] ?? 0,
            ]));
        }

        $model = (new AiRule)->forceFill(['key' => $rule['key'] ?? 'preview', 'is_locked' => (bool) ($rule['is_locked'] ?? false)]);
        $model->setRelation('blocks', $blocks);
        $model->setRelation('connections', $connections);

        return $model;
    }
}
