<?php

namespace App\Actions\UnitOwners;

use App\Enums\UnitOwnerLoginRefusal;
use App\Models\UnitOwner;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdateUnitOwner
{
    public function __construct(private SetUnitOwnerLogin $setLogin) {}

    public function __invoke(User $actor, UnitOwner $unitOwner, string $name, ?string $phone, ?string $notes, ?string $email): UnitOwnerLoginResult
    {
        return DB::transaction(function () use ($actor, $unitOwner, $name, $phone, $notes, $email): UnitOwnerLoginResult {
            $unitOwner = UnitOwner::query()->where('property_id', $unitOwner->property_id)->lockForUpdate()->findOrFail($unitOwner->id);

            if ($unitOwner->archived_at !== null) {
                return UnitOwnerLoginResult::refused(UnitOwnerLoginRefusal::OwnerArchived);
            }

            $result = ($this->setLogin)($actor, $unitOwner, $email, $name);

            if ($result->refusal !== null) {
                return $result;
            }

            $unitOwner->update(['name' => $name, 'phone' => $phone, 'notes' => $notes]);

            activity()->performedOn($unitOwner)->causedBy($actor)->event('unit-owner.updated')
                ->withProperties(['property_id' => $unitOwner->property_id])
                ->log(__('Unit owner updated'));

            return $result;
        });
    }
}
