<?php

namespace App\Data\AiAssistant;

use Spatie\LaravelData\Data;

/**
 * The Versions tab of one AI template. See docs/35-ai-assistant/08-ai-templates-admin.md#versions.
 */
class AiTemplateVersionsData extends Data
{
    /**
     * @param  int|null  $liveNumber  The version guests get, or null before the first publish.
     * @param  bool  $hasDraft  Whether a Restore replaces a saved draft.
     * @param  list<AiTemplateVersionRowData>  $versions  Newest first.
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?int $liveNumber,
        public bool $hasDraft,
        public array $versions,
    ) {}
}
