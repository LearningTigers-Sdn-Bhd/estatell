<?php

namespace App\Services\Staff;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * Which staff hold a temp password that a platform admin made while viewing the property as its staff. Support may
 * read only those passwords. See docs/01-platform/04-impersonation.md.
 */
class SupportAddedStaff
{
    /**
     * The users whose latest temp password came from support. A reset by the hotel makes a new password, so that user
     * drops out.
     *
     * @param  Collection<int, User>  $users
     * @return Collection<int, User>
     */
    public function only(Collection $users): Collection
    {
        $latest = Activity::query()
            ->whereMorphedTo('subject', User::class)
            ->whereIn('subject_id', $users->modelKeys())
            ->whereIn('event', ['staff.created-with-temp-password', 'staff.temp-password-reset'])
            ->with('causer')
            ->orderBy('id')
            ->get()
            ->keyBy('subject_id');

        return $users->filter(function (User $user) use ($latest): bool {
            $activity = $latest->get($user->id);

            return $activity?->causer instanceof User
                && $activity->causer->is_admin
                && $activity->properties->has('impersonated_user_id');
        })->values();
    }
}
