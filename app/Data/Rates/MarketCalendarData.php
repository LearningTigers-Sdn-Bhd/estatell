<?php

namespace App\Data\Rates;

use App\Models\MarketCalendar;
use App\Models\Property;
use Spatie\LaravelData\Data;

/** One calendar on the Holidays and events pages, of the admins and of a property. Needs `dates_count` loaded. */
class MarketCalendarData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        /** Whether a feed fills it, so its dates are not edited by hand. */
        public bool $synced,
        public bool $remindsHotels,
        /** `Y-m-d H:i` in Malaysian time. Null until the feed first had dates. */
        public ?string $syncedAt,
        /** Dates in the year the page shows. */
        public int $datesCount,
        /** Kept by a property for itself, not shared by Estatell. */
        public bool $ownedByProperty,
        /** Whether the reader adds dates to it: a property to its own and the shared ones open to it, admins to those without a feed. */
        public bool $takesDates,
        /** Whether it is on the rate calendar of the property. Always true for the admins. */
        public bool $shown,
        /** False for one filled by a feed, and for a shared one that holds dates of properties. */
        public bool $deletable,
    ) {}

    public static function fromModel(MarketCalendar $calendar, ?Property $property, bool $shown): self
    {
        return new self(
            id: $calendar->id,
            name: $calendar->name,
            synced: $calendar->source !== null,
            remindsHotels: $calendar->reminds_hotels,
            syncedAt: $calendar->synced_at?->timezone('Asia/Kuala_Lumpur')->format('Y-m-d H:i'),
            datesCount: (int) $calendar->dates_count,
            ownedByProperty: $calendar->property_id !== null,
            takesDates: $property === null ? $calendar->source === null : $calendar->property_id !== null || $calendar->takes_property_dates,
            shown: $shown,
            deletable: $calendar->source === null && ! $calendar->takes_property_dates,
        );
    }
}
