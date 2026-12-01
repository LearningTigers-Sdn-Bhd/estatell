<?php

namespace App\Data\Facilities;

use App\Data\Reports\FacilityBookingRow;
use App\Data\Shared\BadgeData;
use Spatie\LaravelData\Data;

/**
 * One booking on the Session Sheet: who, where from, how many and the lines under the name. `notes` is the booking's
 * own note ("Private" first on a private booking); `dietary` and `package` are the reservation's remarks. A booking has
 * a `reservationId` or an `eventId` (non-room), never both. Prices and folios are left out: the Sheet is for front desk
 * staff and guides. See docs/33-facilities/07-activities.md#session-sheet.
 */
class ActivitySessionRowData extends Data
{
    public function __construct(
        public int $id,
        public string $owner,
        public string $ref,
        public ?string $party,
        public int $quantity,
        public BadgeData $status,
        public ?string $phone,
        public ?string $notes,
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
            ref: $row->ref,
            party: $row->party,
            quantity: $row->quantity,
            status: $row->status,
            phone: $row->phone,
            notes: $row->notes === '' ? null : $row->notes,
            dietary: $row->dietary,
            package: $row->package,
            reservationId: $row->reservationId,
            eventId: $row->eventId,
        );
    }
}
