<?php

namespace App\Data\AiAssistant;

use Spatie\LaravelData\Data;

/**
 * One published version on the Versions tab. See docs/35-ai-assistant/08-ai-templates-admin.md#versions.
 */
class AiTemplateVersionRowData extends Data
{
    /**
     * @param  string|null  $publishedAt  As `Y-m-d H:i`.
     * @param  string|null  $publishedBy  The admin's name, or null when the user is gone or it came from a migration.
     * @param  bool  $isLive  Whether guests get this version.
     */
    public function __construct(
        public int $id,
        public int $number,
        public ?string $publishedBy,
        public ?string $publishedAt,
        public bool $isLive,
    ) {}
}
