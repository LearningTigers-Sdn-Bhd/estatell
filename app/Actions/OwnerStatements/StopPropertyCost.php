<?php

namespace App\Actions\OwnerStatements;

use App\Enums\CostRecurrence;
use App\Models\Property;
use App\Models\PropertyCost;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class StopPropertyCost
{
    public function __invoke(User $actor, Property $property, PropertyCost $cost, CarbonImmutable $month): ?string
    {
        return DB::transaction(function () use ($actor, $property, $cost, $month): ?string {
            $cost = $property->propertyCosts()->lockForUpdate()->findOrFail($cost->id);

            if ($cost->archived_at !== null) {
                return __('This cost has been archived.');
            }

            if ($cost->recurrence !== CostRecurrence::Monthly) {
                return __('Only monthly costs can stop repeating.');
            }

            $endsOn = $month->endOfMonth();

            if ($endsOn->toDateString() < $cost->starts_on->toDateString()) {
                return __('Choose a month on or after the start month.');
            }

            if ($cost->ends_on?->toDateString() === $endsOn->toDateString()) {
                return null;
            }

            $cost->update(['ends_on' => $endsOn->toDateString()]);

            activity()->performedOn($cost)->causedBy($actor)->event('property-cost.stopped')
                ->withProperties(['property_id' => $property->id])
                ->log(__('Property cost stopped.'));

            return null;
        });
    }
}
