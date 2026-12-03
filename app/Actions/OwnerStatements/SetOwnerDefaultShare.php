<?php

namespace App\Actions\OwnerStatements;

use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SetOwnerDefaultShare
{
    public function __invoke(User $actor, Property $property, string $percent): bool
    {
        if (Validator::make(['percent' => $percent], ['percent' => ['required', 'decimal:0,2', 'min:0', 'max:100']])->fails()) {
            return false;
        }

        return DB::transaction(function () use ($actor, $property, $percent): bool {
            $settings = $property->settings()->updateOrCreate([], ['owner_default_share_percent' => $percent]);

            activity()->performedOn($property)->causedBy($actor)->event('owner-statement.default-share-set')
                ->withProperties(['property_id' => $property->id, 'owner_default_share_percent' => $settings->owner_default_share_percent])
                ->log(__('Default owner share set'));

            return true;
        });
    }
}
