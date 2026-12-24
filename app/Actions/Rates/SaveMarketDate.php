<?php

namespace App\Actions\Rates;

use App\Models\MarketCalendar;
use App\Models\MarketDate;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaveMarketDate
{
    public function __construct(private SendHolidayRates $sendHolidayRates) {}

    /**
     * Add a holiday or event to a calendar, or change the given one. A new one counts for the given property only, or
     * is shared. New first days clear its sent reminders, so
     * hotels hear about the new dates. Returns false, and writes nothing, when a feed fills either calendar.
     *
     * @param  array{name: string, starts_on: string, ends_on: string, city: string|null, may_change: bool}  $attributes
     * @param  list<string>  $states  Empty for a date that counts everywhere.
     */
    public function __invoke(User $actor, ?Property $property, ?MarketDate $date, MarketCalendar $calendar, array $attributes, array $states): bool
    {
        if ($calendar->source !== null || $date?->calendar->source !== null) {
            return false;
        }

        return DB::transaction(function () use ($actor, $property, $date, $calendar, $attributes, $states): bool {
            $isNew = $date === null;
            sort($states);
            $old = $date === null ? null : [
                'name' => $date->name,
                'starts_on' => $date->starts_on->toDateString(),
                'ends_on' => $date->ends_on->toDateString(),
                'city' => $date->city,
                'may_change' => $date->may_change,
                'calendar' => $date->calendar->name,
                'states' => $date->states()->orderBy('state')->pluck('state')->all(),
            ];
            $oldCalendar = $date?->calendar;
            $date ??= new MarketDate(['property_id' => $property?->id]);
            $date->fill([...$attributes, 'market_calendar_id' => $calendar->id]);

            if (! $isNew && $date->isDirty('starts_on')) {
                $date->reminders()->delete();
            }

            $date->save();
            $date->states()->delete();
            $date->states()->createMany(array_map(fn (string $state): array => ['state' => $state], $states));

            // Moving a date takes it out of its old calendar.
            foreach (collect([$oldCalendar, $calendar])->filter()->unique('id') as $changed) {
                ($this->sendHolidayRates)($changed, $date->property_id);
            }

            activity()
                ->performedOn($date)
                ->causedBy($actor)
                ->event($isNew ? 'market_date.created' : 'market_date.updated')
                ->withProperties(['property_id' => $date->property_id, ...$attributes, 'calendar' => $calendar->name, 'states' => $states, ...($old === null ? [] : ['old' => $old])])
                ->log($isNew ? 'Holiday or event added' : 'Holiday or event updated');

            return true;
        });
    }
}
