<?php

namespace App\Actions\Rates;

use App\Models\MarketDate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeleteMarketDate
{
    /**
     * Delete a date kept by hand. Returns false, and writes nothing, for one a feed fills: the next sync would bring it back.
     */
    public function __invoke(User $actor, MarketDate $date): bool
    {
        if ($date->calendar->source !== null) {
            return false;
        }

        return DB::transaction(function () use ($actor, $date): bool {
            activity()
                ->performedOn($date)
                ->causedBy($actor)
                ->event('market_date.deleted')
                ->withProperties(['property_id' => $date->property_id, 'name' => $date->name, 'starts_on' => $date->starts_on->toDateString(), 'ends_on' => $date->ends_on->toDateString(), 'calendar' => $date->calendar->name])
                ->log('Holiday or event deleted');

            $date->delete();

            return true;
        });
    }
}
