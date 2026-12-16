<?php

namespace App\Data\AiAssistant;

use App\Enums\AiPlace;
use App\Enums\AiTool;
use Spatie\LaravelData\Data;

/**
 * A tool the TOOL block may call, for the canvas picker. See docs/35-ai-assistant/07-ai-templates.md#tool-block.
 */
class AiToolOptionData extends Data
{
    /**
     * @param  string  $value  The code name, which the AI reads in the line.
     * @param  list<string>  $places  The guest places that have the tool.
     * @param  list<string>  $exits  The block's exits with this tool.
     * @param  list<string>  $guestNeeds  What a NEED block right before it must ask for. See `AiTool::guestNeeds()`.
     */
    public function __construct(
        public string $value,
        public string $label,
        public string $summary,
        public array $places,
        public array $exits,
        public array $guestNeeds,
    ) {}

    public static function fromTool(AiTool $tool): self
    {
        return new self(
            value: $tool->value,
            label: $tool->label(),
            summary: $tool->summary(),
            places: array_map(fn (AiPlace $place): string => $place->label(), $tool->guestPlaces()),
            exits: $tool->exits(),
            guestNeeds: array_values($tool->guestNeeds()),
        );
    }
}
