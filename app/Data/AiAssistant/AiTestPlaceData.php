<?php

namespace App\Data\AiAssistant;

use App\Enums\AiPlace;
use App\Enums\AiTool;
use Spatie\LaravelData\Data;

/**
 * A place a test case can run in, with the tools the AI has there. A check may name only those.
 */
class AiTestPlaceData extends Data
{
    /**
     * @param  list<array{value: string, label: string}>  $tools
     */
    public function __construct(
        public string $value,
        public string $label,
        public array $tools,
    ) {}

    public static function fromEnum(AiPlace $place): self
    {
        return new self($place->value, $place->testLabel(), array_map(fn (AiTool $tool): array => ['value' => $tool->value, 'label' => $tool->label()], $place->tools()));
    }
}
