<?php

namespace App\Actions\UnitOwners;

use App\Enums\SellUnit;
use App\Models\Property;
use App\Models\Room;
use App\Models\UnitOwner;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class AssignRoomOwner
{
    public function __invoke(User $actor, Property $property, UnitOwner $unitOwner, Room $room, string $startsOn, ?string $share = null): RoomOwnerResult
    {
        if ($unitOwner->property_id !== $property->id || $room->property_id !== $property->id) {
            return new RoomOwnerResult(refusal: __('This unit or unit owner is unavailable.'));
        }

        try {
            return DB::transaction(function () use ($actor, $property, $unitOwner, $room, $startsOn, $share): RoomOwnerResult {
                $unitOwner = $property->unitOwners()->lockForUpdate()->findOrFail($unitOwner->id);
                $room = $property->rooms()->with('roomType')->lockForUpdate()->findOrFail($room->id);

                if ($unitOwner->archived_at !== null || $room->archived_at !== null || $room->roomType->sell_unit !== SellUnit::Room) {
                    return new RoomOwnerResult(refusal: __('This unit or unit owner is unavailable.'));
                }

                $hasOverlap = $room->ownerContracts()->where('property_id', $property->id)
                    ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $startsOn))
                    ->exists();

                if ($hasOverlap) {
                    return $this->overlap();
                }

                $contract = $room->ownerContracts()->create([
                    'property_id' => $property->id,
                    'unit_owner_id' => $unitOwner->id,
                    'starts_on' => $startsOn,
                    'owner_share_percent' => $share ?? $property->settings()->first()->owner_default_share_percent ?? '70.00',
                ]);

                activity()->performedOn($unitOwner)->causedBy($actor)->event('unit-owner.room-assigned')
                    ->withProperties(['property_id' => $property->id, 'room_id' => $room->id, 'contract_id' => $contract->id, 'owner_share_percent' => $contract->owner_share_percent])
                    ->log(__('Unit assigned to unit owner'));

                return new RoomOwnerResult($contract);
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23P01'
                && str_contains($exception->errorInfo[2] ?? '', '"room_owner_contracts_no_overlap"')) {
                return $this->overlap();
            }

            throw $exception;
        }
    }

    private function overlap(): RoomOwnerResult
    {
        return new RoomOwnerResult(refusal: __('This unit already has an ownership on or after the start date.'));
    }
}
