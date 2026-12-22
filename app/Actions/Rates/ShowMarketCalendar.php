<?php

namespace App\Actions\Rates;

use App\Models\MarketCalendar;
use App\Models\MarketCalendarChoice;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ShowMarketCalendar
{
    /**
     * Show a shared calendar on the rate calendar of the property, or hide it. A hidden one sends the property no reminders.
     */
    public function __invoke(User $actor, Property $property, MarketCalendar $calendar, bool $shown): void
    {
        DB::transaction(function () use ($actor, $property, $calendar, $shown): void {
            MarketCalendarChoice::query()->upsert(
                [['property_id' => $property->id, 'market_calendar_id' => $calendar->id, 'shown' => $shown]],
                ['property_id', 'market_calendar_id'],
                ['shown'],
            );

            activity()
                ->performedOn($calendar)
                ->causedBy($actor)
                ->event($shown ? 'market_calendar.shown' : 'market_calendar.hidden')
                ->withProperties(['property_id' => $property->id, 'name' => $calendar->name])
                ->log($shown ? 'Market calendar shown' : 'Market calendar hidden');
        });
    }
}
