<?php

namespace App\Services\Facilities;

use App\Data\Facilities\ActivitySessionData;
use App\Data\Facilities\ActivitySessionRowData;
use App\Data\Facilities\ActivitySlotData;
use App\Data\Reports\FacilityBookingRow;
use App\Data\Reports\ReportFilters;
use App\Enums\FacilityKind;
use App\Models\Facility;
use App\Models\Property;
use App\Services\Reports\FacilityBookingsReport;
use Carbon\CarbonImmutable;

/**
 * The Session Sheet of one activity session, named by a session key `{facility id}.{Y-m-d}.{H:i}-{H:i}` (the
 * `?session=` of the Activity Calendar). The rows are the Facility bookings report's rows for the activity and date,
 * kept to the session's times, so the Sheet and the participant list never differ. Returns null for a key that does
 * not parse, an activity of another property, a facility, or a time that is no slot of the date.
 * See docs/33-facilities/07-activities.md#session-sheet.
 */
class ActivitySessionBookings
{
    private const string KEY_PATTERN = '/^(\d+)\.(\d{4}-\d{2}-\d{2})\.(\d{2}:\d{2})-(\d{2}:\d{2})$/';

    public function __construct(private ActivityRunSheet $runSheet, private FacilityBookingsReport $report) {}

    public function forKey(Property $property, string $key): ?ActivitySessionData
    {
        if (preg_match(self::KEY_PATTERN, $key, $parts) !== 1) {
            return null;
        }

        [, $facilityId, $day, $startsAt, $endsAt] = $parts;
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $day);

        if ($date === null || $date->toDateString() !== $day) {
            return null;
        }

        $isActivity = Facility::query()
            ->where('property_id', $property->id)
            ->where('kind', FacilityKind::Activity)
            ->whereKey((int) $facilityId)
            ->exists();

        if (! $isActivity) {
            return null;
        }

        $slot = collect($this->runSheet->slots($property, $date))
            ->first(fn (ActivitySlotData $slot): bool => $slot->facilityId === (int) $facilityId && $slot->startsAt === $startsAt && $slot->endsAt === $endsAt);

        if ($slot === null) {
            return null;
        }

        $time = "{$startsAt}–{$endsAt}";
        $rows = array_values(array_filter(
            $this->report->rows($property, new ReportFilters($day, $day, facilityIds: [(int) $facilityId])),
            fn (FacilityBookingRow $row): bool => $row->time === $time,
        ));

        return new ActivitySessionData(
            slot: $slot,
            fromRooms: array_sum(array_map(fn (FacilityBookingRow $row): int => $row->reservationId === null ? 0 : $row->quantity, $rows)),
            nonRoom: array_sum(array_map(fn (FacilityBookingRow $row): int => $row->eventId === null ? 0 : $row->quantity, $rows)),
            rows: array_map(fn (FacilityBookingRow $row): ActivitySessionRowData => ActivitySessionRowData::fromReportRow($row), $rows),
        );
    }
}
