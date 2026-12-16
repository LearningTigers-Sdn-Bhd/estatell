<?php

namespace App\Actions\AiAssistant;

use App\Enums\AiRuleUpdateKind;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\Property;
use App\Models\User;
use App\Services\AiAssistant\AiTemplateUpdateComparison;
use Illuminate\Support\Facades\DB;

/**
 * Takes a template update into a property's draft: the ticked rules of Compare, plus Now unlocked and Now locked, which
 * are always taken. The draft is then based on the template's live version. Guests keep the live rules until Publish.
 * The rows are worked out again here, so only the ticks come from the browser. Returns false when the draft changed
 * since `$draftUpdatedAt` or there is no update. See docs/35-ai-assistant/07-ai-templates.md#template-to-property.
 */
class ApplyAiTemplateUpdate
{
    public function __construct(
        private readonly AiTemplateUpdateComparison $comparison,
        private readonly CopyAiRule $copyRule,
        private readonly StartPropertyAiRulesDraft $startDraft,
    ) {}

    /**
     * @param  list<string>  $tickedKeys  The keys of the ticked rows.
     */
    public function __invoke(User $admin, Property $property, ?string $draftUpdatedAt, array $tickedKeys): bool
    {
        return DB::transaction(function () use ($admin, $property, $draftUpdatedAt, $tickedKeys): bool {
            Property::query()->lockForUpdate()->findOrFail($property->id);

            $draft = AiRuleVersion::query()->where('property_id', $property->id)->draft()->first();

            if ($draft?->updated_at?->toIso8601String() !== $draftUpdatedAt) {
                return false;
            }

            $current = $draft ?? AiRuleVersion::query()->where('property_id', $property->id)->published()->orderByDesc('number')->first();

            if ($current === null || $this->comparison->changes($current) === null) {
                return false;
            }

            $draft ??= ($this->startDraft)($property);
            $update = $this->comparison->changes($draft);

            if ($update === null) {
                return false;
            }

            $taken = [];

            foreach ($update['changes'] as $change) {
                if ($change['kind']->isChoice() && ! in_array($change['key'], $tickedKeys, true)) {
                    continue;
                }

                $position = $change['property']->position ?? $change['to']?->position;

                if ($change['property'] !== null) {
                    AiRule::query()->whereKey($change['property']->id)->delete();
                }

                if ($change['to'] !== null && $change['kind'] !== AiRuleUpdateKind::NowLocked) {
                    ($this->copyRule)($change['to'], $draft, isLocked: false)->update(['position' => $position]);
                }

                $taken[] = $change['key'];
            }

            $draft->update(['based_on_version_id' => $update['to']->id]);
            $draft->touch();

            activity()
                ->performedOn($property)
                ->causedBy($admin)
                ->event('ai-rules.update-applied')
                ->withProperties(['version_id' => $draft->id, 'template_version_id' => $update['to']->id, 'taken' => $taken])
                ->log('AI template update applied to the draft');

            return true;
        });
    }
}
