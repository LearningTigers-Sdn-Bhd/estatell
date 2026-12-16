<?php

namespace App\Services\AiAssistant;

use App\Data\AiAssistant\AiRuleCanvasData;
use App\Data\AiAssistant\AiTemplateCanvasData;
use App\Data\AiAssistant\AiToolOptionData;
use App\Enums\AiTool;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use LogicException;

/**
 * The Flow tab of an AI template: its draft when it has one, else its live version, with the line each rule gives and
 * what a publish would reach.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#the-canvas.
 */
class AiTemplateCanvas
{
    /**
     * The activity events that change or publish a template's draft, for "Someone else saved first".
     */
    private const array DRAFT_EVENTS = ['ai-template.draft-saved', 'ai-template.restored', 'ai-template.published'];

    public function __construct(
        private readonly AiRuleLineBuilder $lineBuilder,
        private readonly AiTemplatePublishImpact $impact,
        private readonly AiDraftSavedFirst $savedFirst,
        private readonly AiTestRuns $testRuns,
    ) {}

    public function forTemplate(AiTemplate $template): AiTemplateCanvasData
    {
        $live = $template->loadMissing('liveVersion')->liveVersion;
        $draft = $template->versions()->draft()->first();
        $version = $draft ?? $live;

        $version?->load(['rules.blocks.needs', 'rules.connections']);

        return new AiTemplateCanvasData(
            id: $template->id,
            key: $template->key,
            name: $template->name,
            liveNumber: $live?->number,
            showsDraft: $draft !== null,
            draftUpdatedAt: $draft?->updated_at?->toIso8601String(),
            rules: $version === null ? [] : $this->rules($version),
            propertyCount: count($this->impact->propertyIds($template)),
            lockedChanges: $draft === null ? 0 : $this->impact->lockedChanges($draft, $live),
            testWarnings: $draft === null ? [] : $this->testRuns->publishWarnings($template, $draft),
            tools: array_map(AiToolOptionData::fromTool(...), AiTool::forTemplates()),
        );
    }

    /**
     * @return list<AiRuleCanvasData>
     */
    private function rules(AiRuleVersion $version): array
    {
        return array_values($this->lineBuilder->inPromptOrder($version->rules)->map(fn (AiRule $rule): AiRuleCanvasData => AiRuleCanvasData::fromModel($rule, $this->line($rule)))->all());
    }

    /**
     * A draft may hold a flow that cannot be built yet; it then has no line.
     */
    private function line(AiRule $rule): ?string
    {
        try {
            return $this->lineBuilder->line($rule);
        } catch (LogicException) {
            return null;
        }
    }

    /**
     * Why a save was refused: who changed or published the draft last, and when, from the activity log.
     */
    public function savedFirstMessage(AiTemplate $template): string
    {
        return $this->savedFirst->message($template, self::DRAFT_EVENTS);
    }
}
