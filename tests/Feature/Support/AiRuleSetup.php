<?php

use App\Enums\AiRuleBlockKind;
use App\Models\AiRule;
use App\Models\AiRuleBlock;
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
 * Draw an arrow from one block's exit to another block of the same rule.
 */
function addAiRuleArrow(AiRuleBlock $from, AiRuleBlock $to, string $exit = 'next'): AiRuleConnection
{
    return AiRuleConnection::factory()->between($from, $to, $exit)->create();
}

/**
 * Add a rule made of one ALWAYS block to a version.
 */
function addAlwaysAiRule(AiRuleVersion $version, string $wording, int $position, bool $locked = false): AiRule
{
    $rule = AiRule::factory()->for($version, 'version')->create(['position' => $position, 'is_locked' => $locked]);
    addAiRuleBlock($rule, AiRuleBlockKind::Always, $wording);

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
