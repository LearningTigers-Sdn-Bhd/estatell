<?php

namespace App\Actions\OwnerStatements;

use App\Enums\CostScope;
use App\Models\Property;
use App\Models\PropertyCost;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdatePropertyCost
{
    /**
     * @param  array{category: string, scope: string, recurrence: string, starts_on: string, ends_on: ?string, ...}  $details
     * @param  list<int>  $roomIds
     */
    public function __invoke(User $actor, Property $property, PropertyCost $cost, array $details, array $roomIds): ?string
    {
        return DB::transaction(function () use ($actor, $property, $cost, $details, $roomIds): ?string {
            // The category lock: a rename or delete of a category waits, so a cost never keeps a name that is gone.
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $cost = $property->propertyCosts()->lockForUpdate()->findOrFail($cost->id);

            if ($cost->archived_at !== null) {
                return __('This cost has been archived.');
            }

            $refusal = CreatePropertyCost::refusal($property, $details, $roomIds);

            if ($refusal !== null) {
                return $refusal;
            }

            $cost->update($details);
            $cost->rooms()->syncWithPivotValues(
                $details['scope'] === CostScope::ChosenUnits->value ? $roomIds : [],
                ['property_id' => $property->id],
            );

            activity()->performedOn($cost)->causedBy($actor)->event('property-cost.updated')
                ->withProperties(['property_id' => $property->id])
                ->log(__('Property cost updated.'));

            return null;
        });
    }
}
