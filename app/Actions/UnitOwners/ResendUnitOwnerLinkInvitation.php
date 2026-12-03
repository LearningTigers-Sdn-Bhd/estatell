<?php

namespace App\Actions\UnitOwners;

use App\Enums\UnitOwnerLinkStatus;
use App\Models\UnitOwner;
use App\Models\User;
use App\Notifications\UnitOwnerLinkInvitation;
use Illuminate\Support\Facades\DB;

class ResendUnitOwnerLinkInvitation
{
    public function __invoke(User $actor, UnitOwner $unitOwner): bool
    {
        return DB::transaction(function () use ($actor, $unitOwner): bool {
            $unitOwner = UnitOwner::query()->where('property_id', $unitOwner->property_id)->lockForUpdate()->findOrFail($unitOwner->id);
            $link = $unitOwner->openLink()
                ->where('property_id', $unitOwner->property_id)
                ->where('status', UnitOwnerLinkStatus::Pending)
                ->with('user')
                ->lockForUpdate()
                ->first();

            if ($unitOwner->archived_at !== null || $link === null || $link->user->deactivated_at !== null || $link->last_sent_at?->gt(now()->subMinutes(5))) {
                return false;
            }

            $link->update(['last_sent_at' => now()]);
            $link->user->notify(new UnitOwnerLinkInvitation($link->id, $unitOwner->property->name, $unitOwner->name));

            activity()->performedOn($unitOwner)->causedBy($actor)->event('unit-owner.login-resent')
                ->withProperties(['property_id' => $unitOwner->property_id, 'user_id' => $link->user_id])
                ->log(__('Unit owner invitation resent'));

            return true;
        });
    }
}
