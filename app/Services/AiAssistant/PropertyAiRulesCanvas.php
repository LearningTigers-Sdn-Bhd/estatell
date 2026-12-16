<?php

namespace App\Services\AiAssistant;

use App\Data\AiAssistant\AiRuleCanvasData;
use App\Data\AiAssistant\AiToolOptionData;
use App\Data\AiAssistant\PropertyAiRulesData;
use App\Enums\AiRuleSource;
use App\Enums\AiTool;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\Property;
use LogicException;

/**
 * The AI rules tab of the admin property page: the property's live rules in prompt order, from the same
 * `AiRuleLineBuilder` as a guest's chat, each marked From template, Property copy or Property only.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#property-page.
 */
class PropertyAiRulesCanvas
{
    public function __construct(private readonly AiRuleLineBuilder $lineBuilder) {}

    public function forProperty(Property $property): PropertyAiRulesData
    {
        $version = $this->lineBuilder->livePropertyVersion($property);
        $basedOn = $version?->basedOn()->with('template')->first();

        return new PropertyAiRulesData(
            liveNumber: $version?->number,
            templateName: $basedOn?->template?->name,
            templateNumber: $basedOn?->number,
            rules: $version === null ? [] : $this->rules($version, $basedOn),
            tools: array_map(AiToolOptionData::fromTool(...), AiTool::forTemplates()),
        );
    }

    /**
     * @return list<AiRuleCanvasData>
     */
    private function rules(AiRuleVersion $version, ?AiRuleVersion $basedOn): array
    {
        $templateKeys = $basedOn?->rules()->pluck('key')->all() ?? [];

        return array_values($this->lineBuilder->propertyRules($version)
            ->map(fn (AiRule $rule): AiRuleCanvasData => AiRuleCanvasData::fromModel(
                $rule,
                $this->line($rule),
                $this->source($rule, $version, $templateKeys),
            ))
            ->all());
    }

    /**
     * A rule of another version is the template's, so it is From template. A rule of the property's version is a Property
     * copy when the template version it is based on has its key, else Property only.
     *
     * @param  list<string>  $templateKeys
     */
    private function source(AiRule $rule, AiRuleVersion $version, array $templateKeys): AiRuleSource
    {
        if ($rule->ai_rule_version_id !== $version->id) {
            return AiRuleSource::FromTemplate;
        }

        return in_array($rule->key, $templateKeys, true) ? AiRuleSource::PropertyCopy : AiRuleSource::PropertyOnly;
    }

    /**
     * A live rule always builds, as Publish checks it. A rule that cannot be built has no line rather than an error page.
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
