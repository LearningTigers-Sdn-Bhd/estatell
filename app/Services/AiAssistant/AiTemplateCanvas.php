<?php

namespace App\Services\AiAssistant;

use App\Data\AiAssistant\AiRuleCanvasData;
use App\Data\AiAssistant\AiTemplateCanvasData;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use LogicException;

/**
 * The Flow tab of an AI template: its draft when it has one, else its live version, with the line each rule gives.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#the-canvas.
 */
class AiTemplateCanvas
{
    public function __construct(private readonly AiRuleLineBuilder $lineBuilder) {}

    public function forTemplate(AiTemplate $template): AiTemplateCanvasData
    {
        $live = $template->loadMissing('liveVersion')->liveVersion;
        $draft = $template->versions()->draft()->first();
        $version = $draft ?? $live;

        $version?->load(['rules.blocks', 'rules.connections']);

        return new AiTemplateCanvasData(
            id: $template->id,
            key: $template->key,
            name: $template->name,
            liveNumber: $live?->number,
            showsDraft: $draft !== null,
            rules: $version === null ? [] : $this->rules($version),
        );
    }

    /**
     * @return list<AiRuleCanvasData>
     */
    private function rules(AiRuleVersion $version): array
    {
        return array_values($version->rules->map(fn (AiRule $rule): AiRuleCanvasData => AiRuleCanvasData::fromModel($rule, $this->line($rule)))->all());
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
}
