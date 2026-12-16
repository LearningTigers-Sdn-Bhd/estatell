<?php

namespace App\Data\AiAssistant;

use App\Data\Shared\BadgeData;
use Spatie\LaravelData\Data;

/**
 * One rule in Compare. See docs/35-ai-assistant/07-ai-templates.md#template-to-property.
 */
class AiTemplateUpdateRowData extends Data
{
    /**
     * @param  string  $key  The rule's key, which Apply sends back when ticked.
     * @param  string  $label  The rule's question, or its first block's name.
     * @param  string|null  $templateLine  What the AI reads from the template's live rule; null when it was removed.
     * @param  string|null  $propertyLine  What the AI reads from this property's rule; null when it has none.
     * @param  bool  $isChoice  Whether the admin ticks it; false for Now unlocked and Now locked.
     * @param  bool  $ticked  Ticked by default.
     */
    public function __construct(
        public string $key,
        public BadgeData $kind,
        public string $description,
        public string $label,
        public ?string $templateLine,
        public ?string $propertyLine,
        public bool $isChoice,
        public bool $ticked,
    ) {}
}
