<?php

namespace App\Actions\AiAssistant;

use App\Jobs\RebuildPropertyAiRulesJob;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\User;
use App\Services\AiAssistant\AiRulePublishChecks;
use App\Services\AiAssistant\AiTemplatePublishImpact;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publishes a template's saved draft as its next version, then queues a rebuild of every property on the template, so
 * its locked rules reach them. Returns null, writing nothing, when the draft changed since the admin opened it or there
 * is no draft. Throws a ValidationException, keyed `block_{id}` or `rule_{id}`, when a publish check fails.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#publishing.
 */
class PublishAiTemplate
{
    public function __construct(
        private readonly AiRulePublishChecks $checks,
        private readonly AiTemplatePublishImpact $impact,
    ) {}

    public function __invoke(User $admin, AiTemplate $template, ?string $draftUpdatedAt): ?AiRuleVersion
    {
        return DB::transaction(function () use ($admin, $template, $draftUpdatedAt): ?AiRuleVersion {
            AiTemplate::query()->lockForUpdate()->findOrFail($template->id);

            $draft = $template->versions()->draft()->first();

            if ($draft === null || $draft->updated_at?->toIso8601String() !== $draftUpdatedAt) {
                return null;
            }

            $problems = $this->checks->problems($draft);

            if ($problems !== []) {
                throw ValidationException::withMessages($problems);
            }

            $live = $template->liveVersion()->first();
            $lockedChanges = $this->impact->lockedChanges($draft, $live);
            $propertyIds = $this->impact->propertyIds($template);

            // `updated_at` stays the last change of the rules, so the test results of the draft stay current.
            AiRuleVersion::withoutTimestamps(fn (): bool => $draft->update([
                'number' => ($live->number ?? 0) + 1,
                'published_at' => now(),
                'published_by_user_id' => $admin->id,
            ]));

            activity()
                ->performedOn($template)
                ->causedBy($admin)
                ->event('ai-template.published')
                ->withProperties(['version_id' => $draft->id, 'number' => $draft->number, 'locked_changes' => $lockedChanges, 'properties' => count($propertyIds)])
                ->log('AI template published');

            foreach ($propertyIds as $propertyId) {
                RebuildPropertyAiRulesJob::dispatch($propertyId);
            }

            return $draft;
        });
    }
}
