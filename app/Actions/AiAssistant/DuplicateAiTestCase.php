<?php

namespace App\Actions\AiAssistant;

use App\Models\AiTemplate;
use App\Models\AiTestCase;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Copies a test case right below the original, named "{name} (copy)". See
 * docs/35-ai-assistant/08-ai-templates-admin.md#test-cases-tab.
 */
class DuplicateAiTestCase
{
    public function __construct(private readonly CopyAiTestCase $copyCase) {}

    public function __invoke(User $admin, AiTestCase $case): AiTestCase
    {
        return DB::transaction(function () use ($admin, $case): AiTestCase {
            $template = AiTemplate::query()->lockForUpdate()->findOrFail($case->ai_template_id);
            $case->refresh()->load('turns.checks.words');

            // `toBase` keeps `updated_at`, so an admin who has a moved case open can still save it.
            $template->testCases()->reorder()->where('position', '>', $case->position)->toBase()->increment('position');

            $copy = ($this->copyCase)($case, $template, $case->position + 1, __(':name (copy)', ['name' => Str::limit($case->name, 240, '')]));

            activity()
                ->performedOn($copy)
                ->causedBy($admin)
                ->event('ai-test-case.duplicated')
                ->withProperties(['ai_template_id' => $template->id, 'copied_from' => $case->id, 'name' => $copy->name])
                ->log('AI test case duplicated');

            return $copy;
        });
    }
}
