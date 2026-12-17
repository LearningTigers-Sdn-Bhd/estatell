<?php

namespace App\Data\Facilities;

use Spatie\LaravelData\Data;

/**
 * The Session Sheet of the Activity Calendar: one session (`slot`, with its places, guide and boat), its Tentative and
 * Confirmed bookings, and how many places come from room reservations (`fromRooms`) and from events (`nonRoom`).
 * `needsVan` says the activity needs a van; `van` is then the trip's van and driver ("Lodge van · Ali"), picked on the
 * Transfers page, or null with no van yet.
 * See docs/33-facilities/07-activities.md#session-sheet.
 */
class ActivitySessionData extends Data
{
    public function __construct(
        public ActivitySlotData $slot,
        public int $fromRooms,
        public int $nonRoom,
        /** @var list<ActivitySessionRowData> */
        public array $rows,
        public bool $needsVan = false,
        public ?string $van = null,
    ) {}
}
