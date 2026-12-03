<?php

namespace App\Actions\OwnerStatements;

use App\Enums\OwnerRevenueBase;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SetOwnerRevenueBase
{
    public function __invoke(User $actor, Property $property, OwnerRevenueBase $base): void
    {
        DB::transaction(function () use ($actor, $property, $base): void {
            $property->settings()->updateOrCreate([], ['owner_revenue_base' => $base]);

            activity()->performedOn($property)->causedBy($actor)->event('owner-statement.base-set')
                ->withProperties(['property_id' => $property->id, 'owner_revenue_base' => $base->value])
                ->log(__('Owner statement revenue base set'));
        });
    }
}
