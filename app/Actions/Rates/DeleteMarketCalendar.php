<?php

namespace App\Actions\Rates;

use App\Models\MarketCalendar;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeleteMarketCalendar
{
    public function __construct(private SendHolidayRates $sendHolidayRates) {}

    /**
     * Delete a calendar kept by hand, with its dates. Returns false, and writes nothing, for one a feed fills and
     * for one with dates of properties, which would be lost.
     */
    public function __invoke(User $actor, MarketCalendar $calendar): bool
    {
        if ($calendar->source !== null || $calendar->takes_property_dates) {
            return false;
        }

        return DB::transaction(function () use ($actor, $calendar): bool {
            activity()
                ->performedOn($calendar)
                ->causedBy($actor)
                ->event('market_calendar.deleted')
                ->withProperties(['property_id' => $calendar->property_id, 'name' => $calendar->name, 'dates' => $calendar->dates()->count()])
                ->log('Market calendar deleted');

            ($this->sendHolidayRates)($calendar);
            $calendar->delete();

            return true;
        });
    }
}
