<?php

namespace App\Actions\UnitOwners;

use App\Models\OwnerStatement;
use App\Models\RoomOwnerContract;
use App\Models\UnitOwner;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SetOwnershipShare
{
    public function __invoke(User $actor, RoomOwnerContract $contract, string $share): bool
    {
        if (Validator::make(['share' => $share], ['share' => ['required', 'decimal:0,2', 'min:0', 'max:100']])->fails()) {
            return false;
        }

        return DB::transaction(function () use ($actor, $contract, $share): bool {
            // Statement issuance takes this same owner lock before calculating the snapshot.
            $owner = UnitOwner::query()->where('property_id', $contract->property_id)
                ->lockForUpdate()->findOrFail($contract->unit_owner_id);
            $contract = $owner->contracts()->where('property_id', $owner->property_id)
                ->lockForUpdate()->findOrFail($contract->id);

            $statements = OwnerStatement::query()
                ->where('property_id', $owner->property_id)
                ->where('unit_owner_id', $owner->id)
                ->where('month', '>=', $contract->starts_on->startOfMonth()->toDateString());

            if ($contract->ends_on !== null) {
                $statements->where('month', '<=', $contract->ends_on->startOfMonth()->toDateString());
            }

            if ($statements->exists()) {
                return false;
            }

            $contract->update(['owner_share_percent' => $share]);

            activity()->performedOn($owner)->causedBy($actor)->event('owner-statement.ownership-share-set')
                ->withProperties([
                    'property_id' => $owner->property_id,
                    'room_id' => $contract->room_id,
                    'contract_id' => $contract->id,
                    'owner_share_percent' => $contract->owner_share_percent,
                ])
                ->log(__('Ownership share set'));

            return true;
        });
    }
}
