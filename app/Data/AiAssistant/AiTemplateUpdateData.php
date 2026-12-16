<?php

namespace App\Data\AiAssistant;

use Spatie\LaravelData\Data;

/**
 * A newer live version of the template a property is based on, and how its rules differ. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#property-page.
 */
class AiTemplateUpdateData extends Data
{
    /**
     * @param  int  $fromNumber  The template version the property's rules are based on.
     * @param  int  $toNumber  The template's live version.
     * @param  list<AiTemplateUpdateRowData>  $rows  In the template's rule order, removed rules last.
     */
    public function __construct(
        public string $templateName,
        public int $fromNumber,
        public int $toNumber,
        public array $rows,
    ) {}
}
