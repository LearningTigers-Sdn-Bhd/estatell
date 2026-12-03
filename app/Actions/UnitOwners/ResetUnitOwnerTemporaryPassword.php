<?php

namespace App\Actions\UnitOwners;

use App\Actions\Staff\CreateStaffWithTemporaryPassword;
use App\Enums\UnitOwnerLinkStatus;
use App\Models\UnitOwner;
use App\Models\UnitOwnerUser;
use App\Models\User;
use App\Services\Staff\TemporaryPasswordGenerator;
use Illuminate\Support\Facades\DB;

class ResetUnitOwnerTemporaryPassword
{
    public function __construct(private TemporaryPasswordGenerator $generator) {}

    /**
     * Replace the unit owner's password with a new temp password that they must change after signing in. The password
     * changes, so `auth.session` signs them out everywhere.
     *
     * Returns false unless the unit owner has an Active link at this property, the user still has `must_change_password` and is not
     * deactivated, and has no open link at another property (that property would be locked out).
     */
    public function __invoke(User $actor, UnitOwner $unitOwner): bool
    {
        return DB::transaction(function () use ($actor, $unitOwner): bool {
            $unitOwner = UnitOwner::query()->lockForUpdate()->findOrFail($unitOwner->id);

            $link = UnitOwnerUser::query()
                ->where('unit_owner_id', $unitOwner->id)
                ->where('property_id', $unitOwner->property_id)
                ->where('status', UnitOwnerLinkStatus::Active->value)
                ->lockForUpdate()
                ->first();

            if (! $link instanceof UnitOwnerUser || $unitOwner->archived_at !== null) {
                return false;
            }

            $user = User::query()->lockForUpdate()->findOrFail($link->user_id);

            $linkedElsewhere = UnitOwnerUser::query()->open()
                ->where('user_id', $user->id)
                ->where('property_id', '<>', $unitOwner->property_id)
                ->exists();

            if (! $user->is_unit_owner || $user->deactivated_at !== null || ! $user->must_change_password || $linkedElsewhere) {
                return false;
            }

            $temporaryPassword = $this->generator->generate();

            $user->forceFill([
                'password' => $temporaryPassword,
                'temporary_password' => $temporaryPassword,
                'temporary_password_expires_at' => now()->addDays(CreateStaffWithTemporaryPassword::VALID_DAYS),
                'must_change_password' => true,
                'temporary_password_shared_at' => null,
            ])->save();

            activity()
                ->performedOn($unitOwner)
                ->causedBy($actor)
                ->event('unit-owner.temp-password-reset')
                ->withProperties(['property_id' => $unitOwner->property_id, 'user_id' => $user->id, 'email' => $user->email])
                ->log('Unit owner temp password reset');

            return true;
        });
    }
}
