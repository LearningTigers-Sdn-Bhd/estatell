<?php

namespace App\Data\AiAssistant;

use App\Models\AiRule;
use App\Models\AiRuleBlock;
use App\Models\AiRuleConnection;
use Spatie\LaravelData\Data;

/**
 * One rule on the AI template canvas: its trigger and question, its blocks, its arrows and the line the AI reads.
 */
class AiRuleCanvasData extends Data
{
    /**
     * @param  string|null  $line  The finished prompt line, or null when the flow cannot be built yet.
     * @param  list<AiRuleBlockCanvasData>  $blocks
     * @param  list<AiRuleArrowData>  $arrows
     */
    public function __construct(
        public int $id,
        public string $key,
        public string $trigger,
        public ?string $question,
        public int $position,
        public bool $isLocked,
        public ?string $line,
        public array $blocks,
        public array $arrows,
    ) {}

    public static function fromModel(AiRule $rule, ?string $line): self
    {
        return new self(
            id: $rule->id,
            key: $rule->key,
            trigger: $rule->trigger->value,
            question: $rule->question,
            position: $rule->position,
            isLocked: $rule->is_locked,
            line: $line,
            blocks: array_values($rule->blocks->map(fn (AiRuleBlock $block): AiRuleBlockCanvasData => AiRuleBlockCanvasData::fromModel($block))->all()),
            arrows: array_values($rule->connections->map(fn (AiRuleConnection $connection): AiRuleArrowData => AiRuleArrowData::fromModel($connection))->all()),
        );
    }
}
