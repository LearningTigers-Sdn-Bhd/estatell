<?php

namespace App\Data\Facilities;

use App\Data\Reports\FacilityBookingRow;
use App\Models\Facility;
use Spatie\LaravelData\Data;

/**
 * One table of the Timeline's day Sheet: an activity session with its times and places, or (with no times) all the
 * bookings of a facility that day. The rows are the Facility bookings report's rows, with the same columns as the
 * Session Sheet. `fromRooms` and `nonRoom` sum the places booked on reservations and on events.
 * See docs/33-facilities/05-timeline-and-report.md#day-sheet.
 */
class FacilityDaySessionData extends Data
{
    public function __construct(
        public ?string $startsAt,
        public ?string $endsAt,
        /** The places booked at the session, like its Activity Calendar card. Null for a facility. */
        public ?int $booked,
        public int $capacity,
        public string $unit,
        public int $fromRooms,
        public int $nonRoom,
        /** @var list<ActivitySessionRowData> */
        public array $rows,
    ) {}

    /**
     * @param  list<FacilityBookingRow>  $rows
     */
    public static function forSession(ActivitySlotData $slot, array $rows): self
    {
        return self::make($slot->startsAt, $slot->endsAt, $slot->booked, $slot->capacity, $slot->unit, $rows);
    }

    /**
     * @param  list<FacilityBookingRow>  $rows
     */
    public static function forFacility(Facility $facility, array $rows): self
    {
        return self::make(null, null, null, $facility->capacity, $facility->booked_by->unit($facility->capacity), $rows);
    }

    /**
     * @param  list<FacilityBookingRow>  $rows
     */
    private static function make(?string $startsAt, ?string $endsAt, ?int $booked, int $capacity, string $unit, array $rows): self
    {
        return new self(
            startsAt: $startsAt,
            endsAt: $endsAt,
            booked: $booked,
            capacity: $capacity,
            unit: $unit,
            fromRooms: array_sum(array_map(fn (FacilityBookingRow $row): int => $row->reservationId === null ? 0 : $row->quantity, $rows)),
            nonRoom: array_sum(array_map(fn (FacilityBookingRow $row): int => $row->eventId === null ? 0 : $row->quantity, $rows)),
            rows: array_map(ActivitySessionRowData::fromReportRow(...), $rows),
        );
    }
}
