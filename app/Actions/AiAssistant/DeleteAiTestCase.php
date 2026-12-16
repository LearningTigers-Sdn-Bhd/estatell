<?php

namespace App\Actions\AiAssistant;

use App\Models\AiTestCase;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a test case for good, with its guest messages and checks. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#test-cases-tab.
 */
class DeleteAiTestCase
{
    public function __invoke(User $admin, AiTestCase $case): void
    {
        DB::transaction(function () use ($admin, $case): void {
            activity()
                ->performedOn($case)
                ->causedBy($admin)
                ->event('ai-test-case.deleted')
                ->withProperties(['ai_template_id' => $case->ai_template_id, 'name' => $case->name])
                ->log('AI test case deleted');

            $case->delete();
        });
    }
}
