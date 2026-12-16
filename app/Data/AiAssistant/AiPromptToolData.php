<?php

namespace App\Data\AiAssistant;

use App\Enums\AiTool;
use Spatie\LaravelData\Data;

/**
 * A tool a rule calls, on the Prompt preview tab: its code name, which picks its icon, and its plain name.
 */
class AiPromptToolData extends Data
{
    public function __construct(
        public string $value,
        public string $label,
    ) {}

    public static function fromEnum(AiTool $tool): self
    {
        return new self($tool->value, $tool->label());
    }
}
