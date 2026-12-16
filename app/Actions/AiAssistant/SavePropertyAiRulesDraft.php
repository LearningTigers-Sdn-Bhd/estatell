<?php

namespace App\Actions\AiAssistant;

use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\Property;
use App\Models\User;
use App\Services\AiAssistant\AiRuleLineBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves a property's AI rules canvas as its draft: its Property copy and Property only rules, never the template's. With
 * no draft yet, the first save makes it, based on the same template version as the live rules. A rule keeps its
 * position; a new rule goes after every rule, the template's too, so the rules keep their place in the prompt. Rules are
 * never locked on a property. Returns null, writing nothing, when the draft changed since the admin opened it. Throws a
 * ValidationException for a From template rule, which only the template can change.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#property-page.
 *
 * @phpstan-import-type SavedRuleInput from \App\Services\AiAssistant\AiRuleInput
 */
class SavePropertyAiRulesDraft
{
    public function __construct(
        private readonly CreateAiRule $createRule,
        private readonly AiRuleLineBuilder $lineBuilder,
    ) {}

    /**
     * @param  list<SavedRuleInput>  $rules
     */
    public function __invoke(User $admin, Property $property, ?string $draftUpdatedAt, array $rules): ?AiRuleVersion
    {
        return DB::transaction(function () use ($admin, $property, $draftUpdatedAt, $rules): ?AiRuleVersion {
            Property::query()->lockForUpdate()->findOrFail($property->id);

            $versions = AiRuleVersion::query()->where('property_id', $property->id);
            $draft = (clone $versions)->draft()->with('rules')->first();

            if ($draft?->updated_at?->toIso8601String() !== $draftUpdatedAt) {
                return null;
            }

            $current = $draft ?? (clone $versions)->published()->orderByDesc('number')->with('rules')->first();
            $templateRules = $current === null ? collect() : $this->lineBuilder->propertyRules($current)
                ->reject(fn (AiRule $rule): bool => $rule->ai_rule_version_id === $current->id);

            $fromTemplate = $templateRules->pluck('key')->all();

            foreach ($rules as $rule) {
                if (in_array($rule['key'], $fromTemplate, true)) {
                    throw ValidationException::withMessages(['rules' => __('From template rules can only be changed on the template.')]);
                }
            }

            /** @var array<string, int> $positions */
            $positions = $current?->rules->pluck('position', 'key')->all() ?? [];
            $next = max([0, ...array_values($positions), ...$templateRules->pluck('position')->all()]) + 1;

            if ($draft === null) {
                $draft = AiRuleVersion::query()->create([
                    'property_id' => $property->id,
                    'based_on_version_id' => $current?->based_on_version_id,
                ]);
            } else {
                AiRule::query()->where('ai_rule_version_id', $draft->id)->delete();
            }

            foreach ($rules as $rule) {
                ($this->createRule)($draft, [...$rule, 'is_locked' => false], $positions[$rule['key']] ?? $next++);
            }

            $draft->touch();

            activity()
                ->performedOn($property)
                ->causedBy($admin)
                ->event('ai-rules.draft-saved')
                ->withProperties(['version_id' => $draft->id, 'rules' => count($rules)])
                ->log('AI rules draft saved');

            return $draft;
        });
    }
}
