<?php

namespace App\Enums;

/**
 * A tab of the Facility bookings report or of the Non-room reservations list: All, Activities or Facilities. Every tab
 * is the same page; Activities and Facilities keep one `FacilityKind`. The value is `?tab` in the URL. See
 * docs/33-facilities/07-activities.md#facility-bookings-report and
 * docs/33-facilities/03-events-and-event-folios.md#events-list-index.
 */
enum FacilityBookingsTab: string
{
    case All = 'all';
    case Activities = 'activities';
    case Facilities = 'facilities';

    public function label(): string
    {
        return match ($this) {
            self::All => __('All'),
            self::Activities => __('Activities'),
            self::Facilities => __('Facilities'),
        };
    }

    /** The kind the tab keeps, or null for All. */
    public function kind(): ?FacilityKind
    {
        return match ($this) {
            self::All => null,
            self::Activities => FacilityKind::Activity,
            self::Facilities => FacilityKind::Facility,
        };
    }
}
