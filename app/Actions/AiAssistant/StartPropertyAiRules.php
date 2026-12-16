<?php

namespace App\Actions\AiAssistant;

use App\Models\AiRuleVersion;
use App\Models\Property;
use App\Services\AiAssistant\PropertyAiRuleLines;
use Illuminate\Support\Facades\DB;

/**
 * Puts a property with no AI rules on the Default template: a published v1 that copies Default's editable rules (its
 * locked rules stay From template), then builds the lines. Returns false, writing nothing, when the property already has
 * rules or there is no published Default. See docs/35-ai-assistant/07-ai-templates.md#template-to-property.
 */
class StartPropertyAiRules
{
    public function __construct(
        private readonly PropertyAiRuleLines $ruleLines,
        private readonly BuildPropertyAiRules $buildRules,
        private readonly CopyAiRule $copyRule,
    ) {}

    public function __invoke(Property $property): bool
    {
        if (AiRuleVersion::query()->where('property_id', $property->id)->exists()) {
            return false;
        }

        $default = $this->ruleLines->defaultVersion();

        if ($default === null) {
            return false;
        }

        $default->load(['rules.blocks.needs', 'rules.connections']);

        DB::transaction(function () use ($property, $default): void {
            $version = AiRuleVersion::query()->create([
                'property_id' => $property->id,
                'number' => 1,
                'based_on_version_id' => $default->id,
                'published_at' => now(),
            ]);

            foreach ($default->rules as $rule) {
                if (! $rule->is_locked) {
                    ($this->copyRule)($rule, $version, isLocked: false);
                }
            }
        });

        ($this->buildRules)($property);

        return true;
    }
}
