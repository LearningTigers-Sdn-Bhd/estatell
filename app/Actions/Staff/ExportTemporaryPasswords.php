<?php

namespace App\Actions\Staff;

use App\Data\Staff\TemporaryPasswordSlipData;
use App\Enums\TemporaryPasswordExportFormat;
use App\Models\Property;
use App\Models\PropertyMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;

class ExportTemporaryPasswords
{
    /**
     * Read the sign-in details of the given staff who still have an unexpired temp password, and log who took them.
     * Staff who may open another property are left out: the password would open that property too.
     * The users are marked as shared (`temporary_password_shared_at`), so the dashboard stops asking for them.
     * The log keeps the format and user ids, never a password.
     *
     * @param  Collection<int, User>  $users  with `roles` loaded for the property's permission team
     * @return BaseCollection<int, TemporaryPasswordSlipData>
     */
    public function __invoke(Property $property, User $actor, Collection $users, TemporaryPasswordExportFormat $format): BaseCollection
    {
        $property->loadMissing('settings');

        $opensElsewhere = PropertyMembership::query()
            ->whereIn('user_id', $users->modelKeys())
            ->where('property_id', '<>', $property->id)
            ->whereNull('deactivated_at')
            ->pluck('user_id');

        $usable = $users
            ->whereNotIn('id', $opensElsewhere)
            ->filter(fn (User $user): bool => $user->temporary_password !== null && $user->temporary_password_expires_at->isFuture())
            ->values();

        if ($usable->isNotEmpty()) {
            User::query()->whereKey($usable->modelKeys())->update(['temporary_password_shared_at' => now()]);

            activity()
                ->performedOn($property)
                ->causedBy($actor)
                ->event('staff.temp-passwords-exported')
                ->withProperties(['property_id' => $property->id, 'format' => $format->value, 'user_ids' => $usable->modelKeys()])
                ->log('Staff temp passwords exported');
        }

        return $usable->toBase()->map(fn (User $user): TemporaryPasswordSlipData => TemporaryPasswordSlipData::fromModel($user, $property));
    }
}
