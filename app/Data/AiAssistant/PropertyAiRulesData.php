<?php

namespace App\Data\AiAssistant;

use Spatie\LaravelData\Data;

/**
 * The AI rules tab of the admin property page: the draft or the live rules, with the templates it can be put on. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#property-page.
 */
class PropertyAiRulesData extends Data
{
    /**
     * @param  int|null  $liveNumber  The property's live version, or null when it has none and gets Default's rules.
     * @param  bool  $showsDraft  Whether the canvas shows the draft rather than the live version.
     * @param  string|null  $draftUpdatedAt  When the draft was last changed, sent back on Save to catch someone else's save.
     * @param  int|null  $templateId  The template the shown version is based on.
     * @param  string|null  $templateName  The template the shown version is based on.
     * @param  int|null  $templateNumber  The template version the shown version is based on.
     * @param  list<AiRuleCanvasData>  $rules  In prompt order, each with its source.
     * @param  list<AiToolOptionData>  $tools  The guest tools a TOOL block may call.
     * @param  list<array{value: string, label: string}>  $templateOptions  The Available templates with a live version,
     *                                                                      plus the current one.
     * @param  bool  $buildFailed  The live rules were published, but their lines could not be built: "Rules not updated".
     * @param  list<AiTemplateVersionRowData>  $versions  Each published version, newest first, for the Versions sheet.
     * @param  AiTemplateUpdateData|null  $update  A newer live version of the template, for the notice and Compare.
     */
    public function __construct(
        public ?int $liveNumber,
        public bool $showsDraft,
        public ?string $draftUpdatedAt,
        public ?int $templateId,
        public ?string $templateName,
        public ?int $templateNumber,
        public array $rules,
        public array $tools,
        public array $templateOptions,
        public bool $buildFailed,
        public array $versions,
        public ?AiTemplateUpdateData $update,
    ) {}
}
