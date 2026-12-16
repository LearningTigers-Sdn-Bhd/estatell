<?php

namespace App\Actions\AiAssistant;

use App\Enums\AiTemplateStatus;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Puts a property's draft on another template: the Property copy rules are replaced by copies of the template's
 * editable rules, the Property only rules are kept, and the draft is based on the template's live version. Its locked
 * rules then come From template. Guests keep the live rules until Publish. With no draft yet, it starts one from the
 * live rules. Returns false, writing nothing, when the template is not Available or has no live version, or the draft
 * changed since the admin opened it. See docs/35-ai-assistant/07-ai-templates.md#template-to-property.
 */
class PickPropertyAiTemplate
{
    public function __construct(private readonly CopyAiRule $copyRule) {}

    public function __invoke(User $admin, Property $property, AiTemplate $template, ?string $draftUpdatedAt): bool
    {
        $templateVersion = $template->liveVersion()->with(['rules.blocks.needs', 'rules.connections'])->first();

        if ($template->status !== AiTemplateStatus::Available || $templateVersion === null) {
            return false;
        }

        return DB::transaction(function () use ($admin, $property, $template, $templateVersion, $draftUpdatedAt): bool {
            Property::query()->lockForUpdate()->findOrFail($property->id);

            $versions = AiRuleVersion::query()->where('property_id', $property->id);
            $draft = (clone $versions)->draft()->first();

            if ($draft?->updated_at?->toIso8601String() !== $draftUpdatedAt) {
                return false;
            }

            $draft ??= $this->draftFromLive($property, (clone $versions)->published()->orderByDesc('number')->first());
            $oldTemplateKeys = $draft->basedOn?->rules()->pluck('key')->all() ?? [];

            AiRule::query()
                ->where('ai_rule_version_id', $draft->id)
                ->whereIn('key', $oldTemplateKeys)
                ->delete();

            foreach ($templateVersion->rules as $rule) {
                if (! $rule->is_locked) {
                    ($this->copyRule)($rule, $draft, isLocked: false);
                }
            }

            $draft->update(['based_on_version_id' => $templateVersion->id]);
            $draft->touch();

            activity()
                ->performedOn($property)
                ->causedBy($admin)
                ->event('ai-rules.template-picked')
                ->withProperties(['version_id' => $draft->id, 'template' => $template->key, 'template_version_id' => $templateVersion->id])
                ->log('AI rules template picked');

            return true;
        });
    }

    /**
     * A new draft holding a copy of the live rules, or an empty one when the property has none yet.
     */
    private function draftFromLive(Property $property, ?AiRuleVersion $live): AiRuleVersion
    {
        $draft = AiRuleVersion::query()->create([
            'property_id' => $property->id,
            'based_on_version_id' => $live?->based_on_version_id,
        ]);

        $live?->load(['rules.blocks.needs', 'rules.connections']);

        foreach ($live->rules ?? [] as $rule) {
            ($this->copyRule)($rule, $draft, isLocked: false);
        }

        return $draft;
    }
}
