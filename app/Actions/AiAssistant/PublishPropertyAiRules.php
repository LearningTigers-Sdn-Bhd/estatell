<?php

namespace App\Actions\AiAssistant;

use App\Models\AiRuleVersion;
use App\Models\Property;
use App\Models\User;
use App\Services\AiAssistant\AiRulePublishChecks;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publishes a property's draft as its next version, then builds its lines at once, so guests get the new rules on the
 * next message. Returns null when the draft is gone or someone saved it since `$draftUpdatedAt`. A failed build keeps
 * the old lines and marks the version "Rules not updated". See docs/35-ai-assistant/08-ai-templates-admin.md#property-page.
 */
class PublishPropertyAiRules
{
    public function __construct(
        private readonly AiRulePublishChecks $checks,
        private readonly BuildPropertyAiRules $build,
    ) {}

    public function __invoke(User $admin, Property $property, ?string $draftUpdatedAt): ?AiRuleVersion
    {
        $published = DB::transaction(function () use ($admin, $property, $draftUpdatedAt): ?AiRuleVersion {
            Property::query()->lockForUpdate()->findOrFail($property->id);

            $draft = AiRuleVersion::query()->where('property_id', $property->id)->draft()->first();

            if ($draft === null || $draft->updated_at?->toIso8601String() !== $draftUpdatedAt) {
                return null;
            }

            $problems = $this->checks->problems($draft);

            if ($problems !== []) {
                throw ValidationException::withMessages($problems);
            }

            $liveNumber = AiRuleVersion::query()->where('property_id', $property->id)->published()->max('number');

            $draft->update([
                'number' => ((int) $liveNumber) + 1,
                'published_at' => now(),
                'published_by_user_id' => $admin->id,
            ]);

            activity()
                ->performedOn($property)
                ->causedBy($admin)
                ->event('ai-rules.published')
                ->withProperties(['version_id' => $draft->id, 'number' => $draft->number])
                ->log('AI rules published');

            return $draft;
        });

        if ($published !== null) {
            ($this->build)($property);
            $published->refresh();
        }

        return $published;
    }
}
