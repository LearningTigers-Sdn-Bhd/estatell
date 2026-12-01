<?php

namespace App\Data\Facilities;

use App\Data\Reports\FacilityBookingRow;
use App\Data\Shared\BadgeData;
use Spatie\LaravelData\Data;

/**
 * One booking on the Session Sheet. Every row has the same fields, whether it is a room booking or a non-room (event)
 * booking, so the table has no column that applies to one kind only:
 *
 * - `owner` is the booker or the event name, and `bookingNumber` the reservation reference or the event number.
 * - `rooms` is the reservation's rooms; null on an event (the Sheet shows "Non-room") or a reservation with no room yet.
 * - `party` is everyone in the reservation's live rooms, or an event's payer (company, else guest).
 * - `adults` and `children` split the booking's head count (`children` is 0 on an Item booking and on older bookings).
 * - `stayFrom`/`stayTo` are the live units' stay or the event's dates (`Y-m-d`); `inHouse` is true while a unit is
 *   checked in.
 * - `notes` is the booking's own note, `eventNotes` an event's own notes, and `dietary` and `package` the reservation's
 *   remarks. `private` marks a private booking.
 *
 * A booking has a `reservationId` or an `eventId`, never both. Prices and folios are left out: the Sheet is for front
 * desk staff and guides. See docs/33-facilities/07-activities.md#session-sheet.
 */
class ActivitySessionRowData extends Data
{
    public function __construct(
        public int $id,
        public string $owner,
        public string $bookingNumber,
        public ?string $rooms,
        public ?string $party,
        public int $adults,
        public int $children,
        public BadgeData $status,
        public ?string $phone,
        public ?string $stayFrom,
        public ?string $stayTo,
        public bool $inHouse,
        public bool $private,
        public ?string $notes,
        public ?string $eventNotes,
        public ?string $dietary,
        public ?string $package,
        public ?int $reservationId,
        public ?int $eventId,
    ) {}

    public static function fromReportRow(FacilityBookingRow $row): self
    {
        return new self(
            id: $row->key,
            owner: $row->owner,
            bookingNumber: $row->reference,
            rooms: $row->eventId === null ? $row->rooms : null,
            party: $row->eventId === null ? $row->party : $row->payer,
            adults: $row->quantity - $row->children,
            children: $row->children,
            status: $row->status,
            phone: $row->phone,
            stayFrom: $row->stayFrom,
            stayTo: $row->stayTo,
            inHouse: $row->inHouse,
            private: $row->private,
            notes: blank($row->bookingNotes) ? null : $row->bookingNotes,
            eventNotes: $row->eventNotes,
            dietary: $row->dietary,
            package: $row->package,
            reservationId: $row->reservationId,
            eventId: $row->eventId,
        );
    }
}
