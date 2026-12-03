<?php

namespace App\Actions\UnitOwners;

use App\Models\RoomOwnerContract;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class EndRoomOwnerContract
{
    public function __invoke(User $actor, RoomOwnerContract $contract, string $endsOn): bool
    {
        return DB::transaction(function () use ($actor, $contract, $endsOn): bool {
            $contract = RoomOwnerContract::query()->where('property_id', $contract->property_id)->lockForUpdate()->findOrFail($contract->id);

            if ($contract->ends_on !== null || $endsOn < $contract->starts_on->toDateString()) {
                return false;
            }

            $contract->update(['ends_on' => $endsOn]);

            activity()->performedOn($contract->unitOwner)->causedBy($actor)->event('unit-owner.ownership-ended')
                ->withProperties(['property_id' => $contract->property_id, 'room_id' => $contract->room_id, 'contract_id' => $contract->id])
                ->log(__('Unit ownership ended'));

            return true;
        });
    }
}
