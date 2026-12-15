<?php

namespace App\Services\AiAssistant;

use App\Data\AiAssistant\AiTemplateVersionRowData;
use App\Data\AiAssistant\AiTemplateVersionsData;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;

/**
 * The Versions tab: each published version of a template, who published it and when. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#versions.
 */
class AiTemplateVersions
{
    public function forTemplate(AiTemplate $template): AiTemplateVersionsData
    {
        $versions = $template->versions()->published()->with('publishedBy')->orderByDesc('number')->get();
        $liveNumber = $versions->first()?->number;

        return new AiTemplateVersionsData(
            id: $template->id,
            name: $template->name,
            liveNumber: $liveNumber,
            hasDraft: $template->versions()->draft()->exists(),
            versions: array_values($versions->map(fn (AiRuleVersion $version): AiTemplateVersionRowData => new AiTemplateVersionRowData(
                id: $version->id,
                number: (int) $version->number,
                publishedBy: $version->publishedBy?->name,
                publishedAt: $version->published_at?->format('Y-m-d H:i'),
                isLive: $version->number === $liveNumber,
            ))->all()),
        );
    }
}
