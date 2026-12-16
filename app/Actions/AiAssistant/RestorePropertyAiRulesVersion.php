<?php

namespace App\Actions\AiAssistant;

use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Copies one of a property's published versions into its draft, replacing a draft there: its Property copy and Property
 * only rules, and the template version it was based on. Guests keep the live rules until Publish. Returns null when the
 * version is not one of the property's published versions.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#property-page.
 */
class RestorePropertyAiRulesVersion
{
    public function __construct(private readonly CopyAiRule $copyRule) {}

    public function __invoke(User $admin, Property $property, AiRuleVersion $version): ?AiRuleVersion
    {
        if ($version->property_id !== $property->id || $version->number === null) {
            return null;
        }

        $version->load(['rules.blocks.needs', 'rules.connections']);

        return DB::transaction(function () use ($admin, $property, $version): AiRuleVersion {
            Property::query()->lockForUpdate()->findOrFail($property->id);

            $draft = AiRuleVersion::query()->where('property_id', $property->id)->draft()->first();

            if ($draft === null) {
                $draft = AiRuleVersion::query()->create(['property_id' => $property->id, 'based_on_version_id' => $version->based_on_version_id]);
            } else {
                AiRule::query()->where('ai_rule_version_id', $draft->id)->delete();
                $draft->update(['based_on_version_id' => $version->based_on_version_id]);
            }

            foreach ($version->rules as $rule) {
                ($this->copyRule)($rule, $draft, false);
            }

            $draft->touch();

            activity()
                ->performedOn($property)
                ->causedBy($admin)
                ->event('ai-rules.restored')
                ->withProperties(['version_id' => $draft->id, 'restored_number' => $version->number])
                ->log('AI rules version copied into the draft');

            return $draft;
        });
    }
}
