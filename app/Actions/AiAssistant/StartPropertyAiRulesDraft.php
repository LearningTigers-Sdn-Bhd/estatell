<?php

namespace App\Actions\AiAssistant;

use App\Models\AiRuleVersion;
use App\Models\Property;

/**
 * Starts a property's draft from its live rules: a copy of each, on the same template version. With no live rules it
 * starts an empty draft. Call it inside the caller's transaction, with the property locked.
 */
class StartPropertyAiRulesDraft
{
    public function __construct(private readonly CopyAiRule $copyRule) {}

    public function __invoke(Property $property): AiRuleVersion
    {
        $live = AiRuleVersion::query()->where('property_id', $property->id)->published()->orderByDesc('number')
            ->with(['rules.blocks.needs', 'rules.connections'])
            ->first();

        $draft = AiRuleVersion::query()->create([
            'property_id' => $property->id,
            'based_on_version_id' => $live?->based_on_version_id,
        ]);

        foreach ($live->rules ?? [] as $rule) {
            ($this->copyRule)($rule, $draft, isLocked: false);
        }

        return $draft;
    }
}
