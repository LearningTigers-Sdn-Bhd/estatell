<?php

use App\Enums\AiRuleBlockKind;
use App\Enums\AiTool;
use App\Models\AiRule;
use App\Models\AiRuleBlock;
use App\Models\AiRuleBlockNeed;
use App\Models\AiRuleConnection;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;

/**
 * Add a block to an AI rule.
 */
function addAiRuleBlock(AiRule $rule, AiRuleBlockKind $kind, ?string $wording = null, string $name = 'Block'): AiRuleBlock
{
    return AiRuleBlock::factory()->for($rule, 'rule')->kind($kind)->create(['wording' => $wording, 'name' => $name]);
}

/**
 * Add a TOOL block that calls a tool to an AI rule.
 */
function addAiToolBlock(AiRule $rule, AiTool $tool, string $name = 'Tool'): AiRuleBlock
{
    return AiRuleBlock::factory()->for($rule, 'rule')->kind(AiRuleBlockKind::Tool)->create(['tool' => $tool, 'name' => $name]);
}

/**
 * Add a NEED block with the admin's own details to an AI rule.
 *
 * @param  list<string>  $details
 */
function addAiNeedBlock(AiRule $rule, array $details = [], string $name = 'Need'): AiRuleBlock
{
    $block = addAiRuleBlock($rule, AiRuleBlockKind::Need, null, $name);

    foreach ($details as $index => $wording) {
        AiRuleBlockNeed::factory()->for($block, 'block')->create(['position' => $index + 1, 'wording' => $wording]);
    }

    return $block;
}

/**
 * Draw an arrow from one block's exit to another block of the same rule.
 */
function addAiRuleArrow(AiRuleBlock $from, AiRuleBlock $to, string $exit = 'next'): AiRuleConnection
{
    return AiRuleConnection::factory()->between($from, $to, $exit)->create();
}

/**
 * Draw the start arrow from a rule's trigger exit to its first block, and return that block.
 */
function startAiRuleAt(AiRuleBlock $first): AiRuleBlock
{
    AiRuleConnection::factory()->start($first)->create();

    return $first;
}

/**
 * Add an Always rule made of one Step to a version.
 */
function addAlwaysAiRule(AiRuleVersion $version, string $wording, int $position, bool $locked = false): AiRule
{
    $rule = AiRule::factory()->for($version, 'version')->create(['position' => $position, 'is_locked' => $locked]);
    startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::Step, $wording));

    return $rule;
}

/**
 * Delete the Default template the migration made, so a test can see what happens without it.
 */
function removeDefaultAiTemplate(): void
{
    $template = AiTemplate::query()->where('key', AiTemplate::DEFAULT_KEY)->sole();
    AiRuleVersion::query()->where('ai_template_id', $template->id)->delete();
    $template->delete();
}

/**
 * The rules of a version as the canvas sends them.
 *
 * @return list<array<string, mixed>>
 */
function aiCanvasRules(AiRuleVersion $version): array
{
    return $version->rules()->with(['blocks.needs', 'connections'])->get()->map(fn (AiRule $rule): array => [
        'key' => $rule->key,
        'trigger' => $rule->trigger->value,
        'question' => $rule->question,
        'is_locked' => $rule->is_locked,
        'blocks' => $rule->blocks->map(fn (AiRuleBlock $block): array => [
            'ref' => (string) $block->id,
            'kind' => $block->kind->value,
            'name' => $block->name,
            'wording' => $block->wording,
            'tool' => $block->tool?->value,
            'needs' => $block->needs->pluck('wording')->all(),
            'x' => $block->x,
            'y' => $block->y,
        ])->all(),
        'arrows' => $rule->connections->map(fn ($arrow): array => [
            'from' => $arrow->from_block_id === null ? null : (string) $arrow->from_block_id,
            'exit' => $arrow->exit,
            'to' => (string) $arrow->to_block_id,
        ])->all(),
    ])->all();
}
