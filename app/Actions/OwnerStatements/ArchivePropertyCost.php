<?php

namespace App\Actions\OwnerStatements;

use App\Models\Property;
use App\Models\PropertyCost;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ArchivePropertyCost
{
    public function __invoke(User $actor, Property $property, PropertyCost $cost): bool
    {
        return DB::transaction(function () use ($actor, $property, $cost): bool {
            $cost = $property->propertyCosts()->lockForUpdate()->findOrFail($cost->id);

            if ($cost->archived_at !== null) {
                return false;
            }

            $cost->update(['archived_at' => now()]);

            activity()->performedOn($cost)->causedBy($actor)->event('property-cost.archived')
                ->withProperties(['property_id' => $property->id])
                ->log(__('Property cost archived.'));

            return true;
        });
    }
}
