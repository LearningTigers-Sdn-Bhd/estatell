<?php

namespace App\Data\Rates;

use App\Enums\HolidaySource;
use App\Models\MarketDate;
use App\Models\MarketDateState;
use Spatie\LaravelData\Data;

/** A holiday or event, on the admin page and the rate calendar. Needs the `calendar` and `states` relations loaded. */
class MarketDateData extends Data
{
    /**
     * @param  list<string>  $states  Empty when it counts everywhere.
     */
    public function __construct(
        public int $id,
        public int $calendarId,
        public string $calendar,
        /** The feed that fills its calendar. Null for one kept by hand. */
        public ?HolidaySource $source,
        public string $name,
        public string $startsOn,
        public string $endsOn,
        public ?string $city,
        public bool $mayChange,
        public array $states,
        /** Added by the property for itself, not shared by Estatell. */
        public bool $ownedByProperty,
    ) {}

    public static function fromModel(MarketDate $date): self
    {
        return new self(
            id: $date->id,
            calendarId: $date->market_calendar_id,
            calendar: $date->calendar->name,
            source: $date->calendar->source,
            name: $date->name,
            startsOn: $date->starts_on->toDateString(),
            endsOn: $date->ends_on->toDateString(),
            city: $date->city,
            mayChange: $date->may_change,
            states: array_values($date->states->map(fn (MarketDateState $state): string => $state->state)->all()),
            ownedByProperty: $date->property_id !== null,
        );
    }
}
