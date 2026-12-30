<?php

namespace App\Actions\Platform;

use App\Models\PropertyGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SetGuestSharing
{
    /**
     * Turn guest sharing on or off for the group, and log the change. Links between guests are kept either way. Setting
     * the same value again does nothing. See docs/11-guests/06-shared-profiles.md#setting.
     */
    public function __invoke(User $admin, PropertyGroup $group, bool $enabled): void
    {
        DB::transaction(function () use ($admin, $group, $enabled): void {
            $group = PropertyGroup::query()->lockForUpdate()->findOrFail($group->id);

            if ($group->share_guest_profiles === $enabled) {
                return;
            }

            $group->update(['share_guest_profiles' => $enabled]);

            activity()
                ->performedOn($group)
                ->causedBy($admin)
                ->event($enabled ? 'property-group.guest-sharing-enabled' : 'property-group.guest-sharing-disabled')
                ->log($enabled ? 'Guest sharing turned on' : 'Guest sharing turned off');
        });
    }
}
