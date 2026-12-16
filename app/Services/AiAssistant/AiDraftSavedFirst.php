<?php

namespace App\Services\AiAssistant;

use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * Why a save of an AI rules draft or a test case was refused: who changed it last, and when, from the activity log.
 * Templates, properties and test cases share it. See docs/35-ai-assistant/08-ai-templates-admin.md#editing-and-saving.
 */
class AiDraftSavedFirst
{
    /**
     * @param  list<string>  $events  The activity events that change the subject.
     * @param  bool  $isTestCase  Whether the subject is a test case, not a draft.
     */
    public function message(Model $subject, array $events, bool $isTestCase = false): string
    {
        $last = Activity::query()
            ->whereIn('event', $events)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->latest('id')
            ->with('causer')
            ->first();

        if ($last === null) {
            return $isTestCase
                ? __('Someone saved this test case first. Reload to see the changes. Your unsaved changes will be lost.')
                : __('Someone saved this draft first. Reload to see the changes. Your unsaved changes will be lost.');
        }

        $causer = $last->causer;

        $message = $isTestCase
            ? ':name saved this test case at :time. Reload to see the changes. Your unsaved changes will be lost.'
            : ':name saved this draft at :time. Reload to see the changes. Your unsaved changes will be lost.';

        return __($message, [
            'name' => $causer instanceof User ? $causer->name : __('Someone'),
            'time' => $last->created_at->setTimezone(BlogPost::TIME_ZONE)->format('d M H:i'),
        ]);
    }
}
