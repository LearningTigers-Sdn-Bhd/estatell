<?php

namespace App\Services\Facilities;

use App\Data\Facilities\ActivitySessionData;
use App\Data\Facilities\ActivitySessionRowData;
use App\Data\Facilities\ActivitySlotData;
use App\Data\Reports\FacilityBookingRow;
use App\Data\Reports\ReportFilters;
use App\Enums\FacilityKind;
use App\Models\Facility;
use App\Models\FacilityBoat;
use App\Models\FacilityGuide;
use App\Models\Property;
use App\Services\Reports\FacilityBookingsReport;
use App\Services\Transfers\ActivityTrips;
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

    public function __construct(private ActivityRunSheet $runSheet, private FacilityBookingsReport $report, private ActivityTrips $activityTrips) {}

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

        $activity = Facility::query()
            ->where('property_id', $property->id)
            ->where('kind', FacilityKind::Activity)
            ->whereKey((int) $facilityId)
            ->first(['id', 'needs_van']);

        if ($activity === null) {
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
            needsVan: $activity->needs_van,
            van: $activity->needs_van ? $this->activityTrips->vanLabel($property, (int) $facilityId, $date, $startsAt, $endsAt) : null,
        );
    }

    /**
     * What the Session Sheet's PDF prints besides the rows: the title, the one-sentence description (as the Sheet words
     * it), and the guide, boatman and boat names. See docs/33-facilities/07-activities.md#session-sheet.
     *
     * @return array{title: string, description: string, guide: ?string, boatman: ?string, boat: ?string}
     */
    public function printHeading(Property $property, ActivitySessionData $session): array
    {
        $slot = $session->slot;
        $boat = $slot->boatId === null ? null : FacilityBoat::query()->withTrashed()->where('property_id', $property->id)->find($slot->boatId);

        return [
            'title' => $slot->facility.', '.CarbonImmutable::parse($slot->date)->format('D j M').', '.$slot->startsAt.'–'.$slot->endsAt,
            'description' => $this->description($session),
            'guide' => $slot->guideId === null ? null : FacilityGuide::query()->withTrashed()->where('property_id', $property->id)->find($slot->guideId)?->name,
            'boatman' => $slot->boatmanId === null ? null : FacilityGuide::query()->withTrashed()->where('property_id', $property->id)->find($slot->boatmanId)?->name,
            'boat' => $boat === null ? null : ($boat->seats === null ? $boat->name : __(':name (:seats seats)', ['name' => $boat->name, 'seats' => $boat->seats])),
        ];
    }

    /** "4 of 25 people booked, 3 from rooms and 1 non-room.", the same sentence as the Sheet's description. */
    private function description(ActivitySessionData $session): string
    {
        $slot = $session->slot;

        if ($slot->booked === 0) {
            return __('No one booked yet. :count places open.', ['count' => $slot->capacity]);
        }

        $booked = __(':booked of :capacity :unit booked', ['booked' => $slot->booked, 'capacity' => $slot->capacity, 'unit' => $slot->unit]);

        return match (true) {
            $slot->booked > $slot->capacity => __(':booked, :over over.', ['booked' => $booked, 'over' => $slot->booked - $slot->capacity]),
            $session->nonRoom === 0 => __(':booked, all from rooms.', ['booked' => $booked]),
            $session->fromRooms === 0 => __(':booked, all non-room.', ['booked' => $booked]),
            default => __(':booked, :rooms from rooms and :events non-room.', ['booked' => $booked, 'rooms' => $session->fromRooms, 'events' => $session->nonRoom]),
        };
    }
}
