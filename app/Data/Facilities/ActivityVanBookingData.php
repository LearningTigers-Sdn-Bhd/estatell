<?php

namespace App\Data\Facilities;

use App\Data\Reports\FacilityBookingRow;
use Spatie\LaravelData\Data;

/**
 * One booking of an activity trip: who goes on the van. `owner` is the booker or the event name and `phone` their phone,
 * both null for a user without `guests.view`. `reference` is the reservation or event number, `rooms` the reservation's
 * rooms (null on an event). A booking has a `reservationId` or an `eventId`, never both.
 * See docs/24-transportation/12-activity-trips.md.
 */
class ActivityVanBookingData extends Data
{
    public function __construct(
        public int $id,
        public ?string $owner,
        public ?string $phone,
        public string $reference,
        public ?string $rooms,
        public int $adults,
        public int $children,
        public int $pax,
        public ?string $notes,
        public ?int $reservationId,
        public ?int $eventId,
    ) {}

    public static function fromReportRow(FacilityBookingRow $row, bool $canViewGuest): self
    {
        return new self(
            id: $row->key,
            owner: $canViewGuest ? $row->owner : null,
            phone: $canViewGuest ? $row->phone : null,
            reference: $row->reference,
            rooms: $row->eventId === null ? $row->rooms : null,
            adults: $row->quantity - $row->children,
            children: $row->children,
            pax: $row->quantity,
            notes: blank($row->bookingNotes) ? null : $row->bookingNotes,
            reservationId: $row->reservationId,
            eventId: $row->eventId,
        );
    }
}
