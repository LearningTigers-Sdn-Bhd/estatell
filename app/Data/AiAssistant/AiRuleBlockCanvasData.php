<?php

namespace App\Data\AiAssistant;

use App\Enums\AiRuleBlockKind;
use App\Models\AiRuleBlock;
use Spatie\LaravelData\Data;

/**
 * One block on the AI template canvas, at its saved position.
 */
class AiRuleBlockCanvasData extends Data
{
    /**
     * @param  list<string>  $exits  The exits to draw. A TOOL's come from its tool, or Found and None before one is picked.
     * @param  list<string>  $needs  A NEED block's own details, in order. The TOOL after it adds its own on screen.
     */
    public function __construct(
        public int $id,
        public string $kind,
        public string $kindLabel,
        public string $name,
        public ?string $wording,
        public ?string $tool,
        public array $exits,
        public array $needs,
        public int $x,
        public int $y,
    ) {}

    public static function fromModel(AiRuleBlock $block): self
    {
        return new self(
            id: $block->id,
            kind: $block->kind->value,
            kindLabel: $block->kind->label(),
            name: $block->name,
            wording: $block->wording,
            tool: $block->tool?->value,
            exits: self::exits($block),
            needs: array_values($block->needs->sortBy('position')->pluck('wording')->all()),
            x: $block->x,
            y: $block->y,
        );
    }

    /**
     * @return list<string>
     */
    private static function exits(AiRuleBlock $block): array
    {
        if ($block->kind === AiRuleBlockKind::Tool) {
            return $block->tool?->exits() ?? ['found', 'none'];
        }

        return $block->kind->exits() ?? [];
    }
}
