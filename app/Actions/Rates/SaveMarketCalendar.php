<?php

namespace App\Actions\Rates;

use App\Models\MarketCalendar;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaveMarketCalendar
{
    /**
     * Add a market calendar, or change the given one: its name and whether its dates send reminders. A new one is
     * shared, or belongs to the given property.
     */
    public function __invoke(User $actor, ?Property $property, ?MarketCalendar $calendar, string $name, bool $remindsHotels): MarketCalendar
    {
        return DB::transaction(function () use ($actor, $property, $calendar, $name, $remindsHotels): MarketCalendar {
            $isNew = $calendar === null;
            $old = $calendar?->only(['name', 'reminds_hotels']);
            $calendar ??= new MarketCalendar(['property_id' => $property?->id]);
            $calendar->fill(['name' => $name, 'reminds_hotels' => $remindsHotels])->save();

            activity()
                ->performedOn($calendar)
                ->causedBy($actor)
                ->event($isNew ? 'market_calendar.created' : 'market_calendar.updated')
                ->withProperties(['property_id' => $calendar->property_id, 'name' => $name, 'reminds_hotels' => $remindsHotels, ...($old === null ? [] : ['old' => $old])])
                ->log($isNew ? 'Market calendar added' : 'Market calendar updated');

            return $calendar;
        });
    }
}
