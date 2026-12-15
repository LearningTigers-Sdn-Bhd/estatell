<?php

namespace App\Services\AiAssistant;

use App\Models\AiRuleLine;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;

/**
 * The rule lines a property's AI assistant follows: its own published lines, or the Default template's live rules when
 * it has none, so a chat is never without rules. See docs/35-ai-assistant/07-ai-templates.md#building-the-lines.
 */
class PropertyAiRuleLines
{
    public function __construct(private readonly AiRuleLineBuilder $builder) {}

    /**
     * The lines in prompt order. Empty only when the property has no lines and there is no published Default.
     *
     * @return list<string>
     */
    public function forProperty(Property $property): array
    {
        /** @var list<string> $lines */
        $lines = AiRuleLine::query()
            ->where('property_id', $property->id)
            ->orderBy('position')
            ->orderBy('id')
            ->pluck('text')
            ->all();

        if ($lines !== []) {
            return $lines;
        }

        $default = $this->defaultVersion();

        return $default === null ? [] : array_column($this->builder->forVersion($default), 'text');
    }

    /**
     * The live version of the Default template, or null when it has none.
     */
    public function defaultVersion(): ?AiRuleVersion
    {
        return AiRuleVersion::query()
            ->whereHas('template', fn (Builder $query) => $query->where('key', AiTemplate::DEFAULT_KEY))
            ->published()
            ->orderByDesc('number')
            ->first();
    }
}
