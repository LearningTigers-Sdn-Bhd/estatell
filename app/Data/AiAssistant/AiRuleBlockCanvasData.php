<?php

namespace App\Data\AiAssistant;

use App\Models\AiRuleBlock;
use Spatie\LaravelData\Data;

/**
 * One block on the AI template canvas, at its saved position.
 */
class AiRuleBlockCanvasData extends Data
{
    public function __construct(
        public int $id,
        public string $kind,
        public string $kindLabel,
        public string $name,
        public ?string $wording,
        public ?string $tool,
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
            x: $block->x,
            y: $block->y,
        );
    }
}
