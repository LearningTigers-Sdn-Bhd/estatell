<?php

namespace App\Actions\AiAssistant;

use App\Enums\AiTemplateStatus;
use App\Models\AiTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Moves a template between Draft, Available and Retired. Returns false, writing nothing, when the move is not allowed:
 * a status the current one cannot reach, Available before the first publish, or retiring Default. Retiring only hides
 * it from new picks; properties already on it keep working.
 */
class SetAiTemplateStatus
{
    public function __invoke(User $admin, AiTemplate $template, AiTemplateStatus $status): bool
    {
        return DB::transaction(function () use ($admin, $template, $status): bool {
            $template = AiTemplate::query()->lockForUpdate()->findOrFail($template->id);

            if (! self::allows($template, $status, $template->liveVersion()->exists())) {
                return false;
            }

            $from = $template->status;
            $template->update(['status' => $status]);

            activity()
                ->performedOn($template)
                ->causedBy($admin)
                ->event('ai-template.status-changed')
                ->withProperties(['from' => $from->value, 'to' => $status->value])
                ->log('AI template status changed');

            return true;
        });
    }

    /**
     * Whether the template may move to this status. The list uses it too, to offer only the moves that work.
     */
    public static function allows(AiTemplate $template, AiTemplateStatus $status, bool $hasLiveVersion): bool
    {
        return match (true) {
            ! $template->status->canTransitionTo($status) => false,
            $status === AiTemplateStatus::Available => $hasLiveVersion,
            $status === AiTemplateStatus::Retired => $template->key !== AiTemplate::DEFAULT_KEY,
            default => true,
        };
    }
}
