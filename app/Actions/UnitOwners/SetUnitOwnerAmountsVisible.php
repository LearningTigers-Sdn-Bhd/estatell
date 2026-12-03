<?php

namespace App\Actions\UnitOwners;

use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SetUnitOwnerAmountsVisible
{
    public function __invoke(User $actor, Property $property, bool $visible): void
    {
        DB::transaction(function () use ($actor, $property, $visible): void {
            $property->settings()->updateOrCreate([], ['unit_owner_show_amounts' => $visible]);

            activity()->performedOn($property)->causedBy($actor)->event('unit-owner.amounts-visibility-set')
                ->withProperties(['property_id' => $property->id, 'visible' => $visible])
                ->log(__('Unit owner amounts visibility set'));
        });
    }
}
