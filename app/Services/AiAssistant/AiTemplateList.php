<?php

namespace App\Services\AiAssistant;

use App\Data\AiAssistant\AiTemplateData;
use App\Models\AiTemplate;
use Illuminate\Support\Facades\DB;

/**
 * The rows of Admin › Content › AI templates: Default first, then Available, Draft and Retired, each by name. The list is
 * small, so it loads once and the browser filters it. See docs/35-ai-assistant/08-ai-templates-admin.md#the-list.
 */
class AiTemplateList
{
    /**
     * @return list<AiTemplateData>
     */
    public function rows(): array
    {
        $templates = AiTemplate::query()
            ->with('liveVersion')
            ->orderByRaw('case when key = ? then 0 else 1 end', [AiTemplate::DEFAULT_KEY])
            ->orderByRaw("case status when 'available' then 0 when 'draft' then 1 else 2 end")
            ->orderBy('name')
            ->get();

        $propertiesCounts = $this->propertiesOnLiveRules();
        $inUse = $this->templatesInUse();

        return array_values($templates->map(fn (AiTemplate $template): AiTemplateData => AiTemplateData::fromModel(
            $template,
            $propertiesCounts[$template->id] ?? 0,
            in_array($template->id, $inUse, true),
        ))->all());
    }

    /**
     * Template options for the Add template dialog: only those with a live version, Default first.
     *
     * @return list<array{value: string, label: string}>
     */
    public function copyOptions(): array
    {
        return array_values(AiTemplate::query()
            ->whereHas('versions', fn ($query) => $query->whereNotNull('number'))
            ->orderByRaw('case when key = ? then 0 else 1 end', [AiTemplate::DEFAULT_KEY])
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (AiTemplate $template): array => ['value' => (string) $template->id, 'label' => $template->name])
            ->all());
    }

    /**
     * Per template, the properties whose newest published version is based on one of its versions.
     *
     * @return array<int, int>
     */
    private function propertiesOnLiveRules(): array
    {
        return DB::table('ai_rule_versions as property_version')
            ->join('ai_rule_versions as template_version', 'template_version.id', '=', 'property_version.based_on_version_id')
            ->whereNotNull('property_version.property_id')
            ->whereRaw('property_version.number = (select max(newest.number) from ai_rule_versions as newest where newest.property_id = property_version.property_id)')
            ->groupBy('template_version.ai_template_id')
            ->selectRaw('template_version.ai_template_id, count(distinct property_version.property_id) as properties')
            ->pluck('properties', 'ai_template_id')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    /**
     * The templates any property version is based on, drafts and old versions included. These cannot be deleted.
     *
     * @return list<int>
     */
    private function templatesInUse(): array
    {
        return DB::table('ai_rule_versions as property_version')
            ->join('ai_rule_versions as template_version', 'template_version.id', '=', 'property_version.based_on_version_id')
            ->whereNotNull('property_version.property_id')
            ->distinct()
            ->pluck('template_version.ai_template_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }
}
