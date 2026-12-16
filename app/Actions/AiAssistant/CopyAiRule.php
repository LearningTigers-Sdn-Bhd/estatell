<?php

namespace App\Actions\AiAssistant;

use App\Models\AiRule;
use App\Models\AiRuleVersion;

/**
 * Copies a rule, with its blocks, needs and arrows, into another version under the same key, so Compare can still
 * match it. Needs `blocks.needs` and `connections` loaded. The caller wraps it in a transaction.
 */
class CopyAiRule
{
    public function __invoke(AiRule $rule, AiRuleVersion $version, bool $isLocked): AiRule
    {
        $copy = $version->rules()->create([
            'key' => $rule->key,
            'trigger' => $rule->trigger,
            'question' => $rule->question,
            'position' => $rule->position,
            'is_locked' => $isLocked,
        ]);

        /** @var array<int, int> $blockIds */
        $blockIds = [];

        foreach ($rule->blocks as $block) {
            $blockCopy = $copy->blocks()->create($block->only(['kind', 'name', 'wording', 'tool', 'x', 'y']));
            $blockCopy->needs()->createMany($block->needs->map->only(['position', 'wording'])->all());
            $blockIds[$block->id] = $blockCopy->id;
        }

        foreach ($rule->connections as $connection) {
            $copy->connections()->create([
                'from_block_id' => $connection->from_block_id === null ? null : $blockIds[$connection->from_block_id],
                'exit' => $connection->exit,
                'to_block_id' => $blockIds[$connection->to_block_id],
            ]);
        }

        return $copy;
    }
}
