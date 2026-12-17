<?php

namespace App\Data\Reports;

use App\Data\Shared\BadgeData;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * One row of the Facility bookings report: one booking. The property names are the column keys of
 * `ReportKey::FacilityBookings`. `key` is the booking id, `date` is `Y-m-d` and `time` is "20:00–22:00". `owner` is the
 * event name or the reservation's booker, `ref` the event number, or the reservation's rooms (its reference when no
 * room is set). `guide`, `boatman` and `boat` are the crew of the booking's session, null when none is picked.
 * `facilityId` is the booked facility, so a reader groups by it without another query.
 * `sessionBooked` is the section's full total while the report keeps only room or only non-room bookings, else null.
 * `amount` is the price before tax, null when charged by hand. `section` groups the rows of one facility,
 * date and time, and `capacity` and `unit` give its subtotal. `party` is everyone in the reservation's live rooms
 * (`GuestParty`); an event has none. `package` is the reservation's Package remark, and `reservationId` and `eventId`
 * name the owner; none of the three is a column, the Session Sheet uses them. So are the rest after them: `reference` is
 * the reservation reference or the event number, `rooms` the reservation's rooms (null for an event or no room yet),
 * `children` how many of `quantity` are children, `private` the flag, `bookingNotes` the booking's own note without the
 * "Private" prefix, `stayFrom`/`stayTo` the live units' stay or the
 * event's dates (`Y-m-d`), `inHouse` whether a live unit is checked in, and `eventNotes` the event's own notes.
 */
class FacilityBookingRow extends Data implements ReportRow
{
    public function __construct(
        public int $key,
        public string $date,
        public string $time,
        public string $facility,
        public string $owner,
        public string $ref,
        public int $quantity,
        public BadgeData $status,
        public ?string $phone,
        public string $folio,
        public ?string $amount,
        public ?string $notes,
        public ?string $dietary,
        public string $section,
        public int $capacity,
        public string $unit,
        public bool $counts,
        public ?string $crew = null,
        public ?string $party = null,
        public ?string $package = null,
        public ?int $reservationId = null,
        public ?int $eventId = null,
        public string $reference = '',
        public ?string $rooms = null,
        public int $children = 0,
        public bool $private = false,
        public ?string $bookingNotes = null,
        public ?string $stayFrom = null,
        public ?string $stayTo = null,
        public bool $inHouse = false,
        public ?string $eventNotes = null,
        public ?string $guide = null,
        public ?string $boatman = null,
        public ?string $boat = null,
        public ?int $sessionBooked = null,
        public ?int $facilityId = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public function cells(): array
    {
        return [
            'date' => CarbonImmutable::parse($this->date)->format('j M Y'),
            'time' => $this->time,
            'facility' => $this->facility,
            'guide' => $this->guide ?? '',
            'boatman' => $this->boatman ?? '',
            'boat' => $this->boat ?? '',
            'owner' => $this->owner,
            'party' => $this->party ?? '',
            'ref' => $this->ref,
            'quantity' => (string) $this->quantity,
            'status' => $this->status->label,
            'phone' => $this->phone ?? '',
            'folio' => $this->folio,
            'amount' => $this->amount === null ? '' : number_format((float) $this->amount, 2),
            'notes' => $this->notes ?? '',
            'dietary' => $this->dietary ?? '',
        ];
    }

    /**
     * @return array<string, int|float|string>
     */
    public function values(): array
    {
        return [
            'date' => $this->date,
            'time' => $this->time,
            'facility' => $this->facility,
            'guide' => $this->guide ?? '',
            'boatman' => $this->boatman ?? '',
            'boat' => $this->boat ?? '',
            'owner' => $this->owner,
            'party' => $this->party ?? '',
            'ref' => $this->ref,
            'quantity' => $this->quantity,
            'status' => $this->status->label,
            'phone' => $this->phone ?? '',
            'folio' => $this->folio,
            'amount' => $this->amount === null ? '' : round((float) $this->amount, 2),
            'notes' => $this->notes ?? '',
            'dietary' => $this->dietary ?? '',
        ];
    }
}
