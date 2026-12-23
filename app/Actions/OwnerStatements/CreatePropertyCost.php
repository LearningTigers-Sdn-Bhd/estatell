<?php

namespace App\Actions\OwnerStatements;

use App\Enums\CostRecurrence;
use App\Enums\CostScope;
use App\Enums\PropertyCostCategory;
use App\Enums\SellUnit;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreatePropertyCost
{
    /**
     * @param  array{category: string, scope: string, recurrence: string, starts_on: string, ends_on: ?string, ...}  $details
     * @param  list<int>  $roomIds
     */
    public function __invoke(User $actor, Property $property, array $details, array $roomIds): ?string
    {
        return DB::transaction(function () use ($actor, $property, $details, $roomIds): ?string {
            // The category lock: a rename or delete of a category waits, so a cost never keeps a name that is gone.
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $refusal = self::refusal($property, $details, $roomIds);

            if ($refusal !== null) {
                return $refusal;
            }

            $cost = $property->propertyCosts()->create([...$details, 'created_by' => $actor->id]);

            if ($details['scope'] === CostScope::ChosenUnits->value) {
                $cost->rooms()->syncWithPivotValues($roomIds, ['property_id' => $property->id]);
            }

            activity()->performedOn($cost)->causedBy($actor)->event('property-cost.created')
                ->withProperties(['property_id' => $property->id])
                ->log(__('Property cost added.'));

            return null;
        });
    }

    /**
     * @param  array{category: string, scope: string, recurrence: string, starts_on: string, ends_on: ?string, ...}  $details
     * @param  list<int>  $roomIds
     */
    public static function refusal(Property $property, array $details, array $roomIds): ?string
    {
        if (! PropertyCostCategory::isAvailable($property, $details['category'])) {
            return __('The categories changed. Choose a category from the list.');
        }

        if ($details['scope'] === CostScope::ChosenUnits->value && $roomIds === []) {
            return __('Choose at least one unit.');
        }

        if ($roomIds !== [] && $property->rooms()->whereKey($roomIds)
            ->whereRelation('roomType', 'sell_unit', SellUnit::Room)->count() !== count($roomIds)) {
            return __('Choose rooms sold as units at this property.');
        }

        if ($details['ends_on'] !== null && ($details['recurrence'] !== CostRecurrence::Monthly->value
            || $details['ends_on'] < $details['starts_on'])) {
            return __('The end month must be on or after the start month of a monthly cost.');
        }

        return null;
    }
}
