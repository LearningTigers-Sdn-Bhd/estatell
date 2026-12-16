<?php

namespace App\Services\AiAssistant;

use App\Data\AiAssistant\AiRuleCanvasData;
use App\Data\AiAssistant\AiTemplateVersionRowData;
use App\Data\AiAssistant\AiToolOptionData;
use App\Data\AiAssistant\PropertyAiRulesData;
use App\Enums\AiRuleSource;
use App\Enums\AiTemplateStatus;
use App\Enums\AiTool;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * The AI rules tab of the admin property page: the property's draft when it has one, else its live rules, in prompt order, from the same
 * `AiRuleLineBuilder` as a guest's chat, each marked From template, Property copy or Property only.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#property-page.
 */
class PropertyAiRulesCanvas
{
    public function __construct(
        private readonly AiRuleLineBuilder $lineBuilder,
        private readonly AiTemplateUpdateComparison $updateComparison,
    ) {}

    public function forProperty(Property $property): PropertyAiRulesData
    {
        $live = $this->lineBuilder->livePropertyVersion($property);
        $draft = AiRuleVersion::query()->where('property_id', $property->id)->draft()
            ->with(['rules.blocks.needs', 'rules.connections'])
            ->first();
        $version = $draft ?? $live;
        $basedOn = $version?->basedOn()->with('template')->first();

        return new PropertyAiRulesData(
            liveNumber: $live?->number,
            showsDraft: $draft !== null,
            draftUpdatedAt: $draft?->updated_at?->toIso8601String(),
            templateId: $basedOn?->ai_template_id,
            templateName: $basedOn?->template?->name,
            templateNumber: $basedOn?->number,
            rules: $version === null ? [] : $this->rules($version, $basedOn),
            tools: array_map(AiToolOptionData::fromTool(...), AiTool::forTemplates()),
            templateOptions: $this->templateOptions($basedOn?->ai_template_id),
            buildFailed: $live?->build_failed_at !== null,
            versions: $this->versions($property),
            update: $this->updateComparison->forProperty($property),
        );
    }

    /**
     * Each published version, newest first.
     *
     * @return list<AiTemplateVersionRowData>
     */
    private function versions(Property $property): array
    {
        $versions = AiRuleVersion::query()->where('property_id', $property->id)->published()
            ->with('publishedBy')->orderByDesc('number')->get();
        $liveNumber = $versions->first()?->number;

        return array_values($versions->map(fn (AiRuleVersion $version): AiTemplateVersionRowData => new AiTemplateVersionRowData(
            id: $version->id,
            number: (int) $version->number,
            publishedBy: $version->publishedBy?->name,
            publishedAt: $version->published_at?->format('Y-m-d H:i'),
            isLive: $version->number === $liveNumber,
        ))->all());
    }

    /**
     * The templates a property can be put on: Available ones with a live version, and the one it is on, so the picker
     * always shows it.
     *
     * @return list<array{value: string, label: string}>
     */
    private function templateOptions(?int $currentId): array
    {
        return array_values(AiTemplate::query()
            ->where(fn (Builder $query) => $query
                ->where('status', AiTemplateStatus::Available)
                ->when($currentId !== null, fn (Builder $query) => $query->orWhere('id', $currentId)))
            ->whereHas('versions', fn (Builder $query) => $query->whereNotNull('number'))
            ->orderBy('name')
            ->get()
            ->map(fn (AiTemplate $template): array => ['value' => (string) $template->id, 'label' => $template->name])
            ->all());
    }

    /**
     * @return list<AiRuleCanvasData>
     */
    private function rules(AiRuleVersion $version, ?AiRuleVersion $basedOn): array
    {
        $templateKeys = array_values($basedOn?->rules()->get()->map(fn (AiRule $rule): string => $rule->key)->all() ?? []);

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
