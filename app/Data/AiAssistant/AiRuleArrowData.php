<?php

namespace App\Data\AiAssistant;

use App\Models\AiRuleConnection;
use Spatie\LaravelData\Data;

/**
 * One arrow on the AI template canvas, from a block's exit (next, yes, else, ...) to another block of the same rule.
 * The start arrow, from the rule's trigger, has no from block and the exit `start`.
 */
class AiRuleArrowData extends Data
{
    public function __construct(
        public int $id,
        public ?int $fromBlockId,
        public string $exit,
        public int $toBlockId,
    ) {}

    public static function fromModel(AiRuleConnection $connection): self
    {
        return new self(
            id: $connection->id,
            fromBlockId: $connection->from_block_id,
            exit: $connection->exit,
            toBlockId: $connection->to_block_id,
        );
    }
}
