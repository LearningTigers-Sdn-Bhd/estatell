<?php

namespace App\Actions\UnitOwners;

use App\Enums\UnitOwnerLinkStatus;
use App\Models\UnitOwner;
use App\Models\User;
use App\Services\NightAudit\CurrentBusinessDate;
use Illuminate\Support\Facades\DB;

class ArchiveUnitOwner
{
    public function __construct(private CurrentBusinessDate $businessDate) {}

    public function __invoke(User $actor, UnitOwner $unitOwner): bool
    {
        return DB::transaction(function () use ($actor, $unitOwner): bool {
            $unitOwner = UnitOwner::query()->where('property_id', $unitOwner->property_id)->lockForUpdate()->findOrFail($unitOwner->id);
            $property = $unitOwner->property;
            $today = $this->businessDate->date($property) ?? now($property->settings?->time_zone);

            $hasOwnership = $unitOwner->contracts()->where('property_id', $property->id)
                ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))
                ->exists();

            if ($unitOwner->archived_at !== null || $hasOwnership) {
                return false;
            }

            $link = $unitOwner->openLink()->where('property_id', $property->id)->lockForUpdate()->first();
            $link?->update(['status' => UnitOwnerLinkStatus::Revoked, 'revoked_at' => now()]);
            $unitOwner->update(['archived_at' => now()]);

            activity()->performedOn($unitOwner)->causedBy($actor)->event('unit-owner.archived')
                ->withProperties(['property_id' => $property->id])
                ->log(__('Unit owner archived'));

            return true;
        });
    }
}
