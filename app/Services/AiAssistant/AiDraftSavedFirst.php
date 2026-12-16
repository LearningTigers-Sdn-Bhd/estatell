<?php

namespace App\Services\AiAssistant;

use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * Why a save of an AI rules draft was refused: who changed the draft last, and when, from the activity log. Templates
 * and properties share it. See docs/35-ai-assistant/08-ai-templates-admin.md#editing-and-saving.
 */
class AiDraftSavedFirst
{
    /**
     * @param  list<string>  $events  The activity events that change the draft.
     */
    public function message(Model $subject, array $events): string
    {
        $last = Activity::query()
            ->whereIn('event', $events)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->latest('id')
            ->with('causer')
            ->first();

        if ($last === null) {
            return __('Someone saved this draft first. Reload to see the changes. Your unsaved changes will be lost.');
        }

        $causer = $last->causer;

        return __(':name saved this draft at :time. Reload to see the changes. Your unsaved changes will be lost.', [
            'name' => $causer instanceof User ? $causer->name : __('Someone'),
            'time' => $last->created_at->setTimezone(BlogPost::TIME_ZONE)->format('d M H:i'),
        ]);
    }
}
