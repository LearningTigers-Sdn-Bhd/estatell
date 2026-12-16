<?php

namespace App\Actions\AiAssistant;

use App\Models\AiTemplate;
use App\Models\AiTestCase;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Swaps a test case with the one above or below it in its group. The groups keep their order, because the two cases
 * only trade positions. Returns false, writing nothing, at the top or bottom of the group. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#test-cases-tab.
 */
class MoveAiTestCase
{
    public function __invoke(User $admin, AiTestCase $case, bool $up): bool
    {
        return DB::transaction(function () use ($admin, $case, $up): bool {
            $template = AiTemplate::query()->lockForUpdate()->findOrFail($case->ai_template_id);
            $case->refresh();

            $neighbour = $template->testCases()
                ->where('group_name', $case->group_name)
                ->where('position', $up ? '<' : '>', $case->position)
                ->reorder('position', $up ? 'desc' : 'asc')
                ->first();

            if ($neighbour === null) {
                return false;
            }

            // `toBase` keeps `updated_at`, so an admin who has a moved case open can still save it.
            AiTestCase::query()->whereKey($case->id)->toBase()->update(['position' => $neighbour->position]);
            AiTestCase::query()->whereKey($neighbour->id)->toBase()->update(['position' => $case->position]);

            activity()
                ->performedOn($case)
                ->causedBy($admin)
                ->event('ai-test-case.moved')
                ->withProperties(['ai_template_id' => $template->id, 'name' => $case->name, 'direction' => $up ? 'up' : 'down'])
                ->log('AI test case moved');

            return true;
        });
    }
}
