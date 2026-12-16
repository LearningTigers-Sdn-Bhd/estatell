<?php

namespace App\Actions\AiAssistant;

use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Services\AiAssistant\AiRuleInput;

/**
 * Creates one rule from the canvas in a version, with its blocks, NEED details and arrows. Blocks are named by `ref` in
 * the input and get new ids here. A NEED block's details come without empty rows. The caller wraps it in a transaction.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#editing-and-saving.
 *
 * @phpstan-import-type SavedRuleInput from AiRuleInput
 */
class CreateAiRule
{
    public function __construct(private readonly AiRuleInput $ruleInput) {}

    /**
     * @param  SavedRuleInput  $input
     */
    public function __invoke(AiRuleVersion $version, array $input, int $position): AiRule
    {
        $rule = $version->rules()->create([
            'key' => $input['key'],
            'trigger' => $input['trigger'],
            'question' => $input['question'] ?? null,
            'position' => $position,
            'is_locked' => $input['is_locked'],
        ]);

        /** @var array<string, int> $ids */
        $ids = [];

        foreach ($input['blocks'] as $block) {
            $created = $rule->blocks()->create([
                'kind' => $block['kind'],
                'name' => $block['name'],
                'wording' => $block['wording'] ?? null,
                'tool' => $block['tool'] ?? null,
                'x' => $block['x'],
                'y' => $block['y'],
            ]);

            $created->needs()->createMany($this->ruleInput->needs($block));
            $ids[(string) $block['ref']] = $created->id;
        }

        foreach ($input['arrows'] as $arrow) {
            $rule->connections()->create([
                'from_block_id' => ($arrow['from'] ?? null) === null ? null : $ids[(string) $arrow['from']],
                'exit' => $arrow['exit'],
                'to_block_id' => $ids[(string) $arrow['to']],
            ]);
        }

        return $rule;
    }
}
