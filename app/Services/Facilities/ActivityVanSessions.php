<?php

namespace App\Services\Facilities;

use App\Data\Facilities\ActivityVanBookingData;
use App\Data\Facilities\ActivityVanSessionData;
use App\Data\Reports\FacilityBookingRow;
use App\Data\Reports\ReportFilters;
use App\Enums\FacilityKind;
use App\Models\Facility;
use App\Models\Property;
use App\Services\Reports\FacilityBookingsReport;
use Carbon\CarbonImmutable;

/**
 * The booked sessions of the activities that need a van (`needs_van`), for the Transfers page: one per activity, date
 * and time with a Tentative or Confirmed booking, by date, start time and activity. The bookings are the Facility
 * bookings report's rows, so the van list and the participant list never differ. A session with no live booking is not
 * a trip. See docs/24-transportation/12-activity-trips.md.
 */
class ActivityVanSessions
{
    public function __construct(private FacilityBookingsReport $report) {}

    /**
     * The sessions of the dates, of every activity that needs a van or only of `$facilityId`.
     *
     * @return list<ActivityVanSessionData>
     */
    public function sessions(Property $property, CarbonImmutable $from, CarbonImmutable $to, bool $canViewGuest, ?int $facilityId = null): array
    {
        $activities = $this->activities($property, $facilityId);

        if ($activities === []) {
            return [];
        }

        $rows = $this->report->rows($property, new ReportFilters($from->toDateString(), $to->toDateString(), facilityIds: array_keys($activities)));
        $sessions = $this->grouped($rows, $activities, $canViewGuest);
        usort($sessions, fn (ActivityVanSessionData $a, ActivityVanSessionData $b): int => [$a->date, $a->startsAt, $a->activity] <=> [$b->date, $b->startsAt, $b->activity]);

        return $sessions;
    }

    /**
     * The booked session of an activity that needs a van on the date at the times (`H:i`), or null when there is none.
     */
    public function find(Property $property, int $facilityId, CarbonImmutable $date, string $startsAt, string $endsAt): ?ActivityVanSessionData
    {
        $key = ActivityVanSessionData::keyOf($facilityId, $date->toDateString(), $startsAt, $endsAt);

        foreach ($this->sessions($property, $date, $date, false, $facilityId) as $session) {
            if ($session->key === $key) {
                return $session;
            }
        }

        return null;
    }

    /**
     * The names of the activities that need a van, by id.
     *
     * @return array<int, string>
     */
    private function activities(Property $property, ?int $facilityId): array
    {
        return Facility::query()
            ->where('property_id', $property->id)
            ->where('kind', FacilityKind::Activity)
            ->where('needs_van', true)
            ->when($facilityId !== null, fn ($query) => $query->whereKey($facilityId))
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * The report rows as one session per activity, date and time (the row's `time` is "HH:MM–HH:MM").
     *
     * @param  list<FacilityBookingRow>  $rows
     * @param  array<int, string>  $activities
     * @return list<ActivityVanSessionData>
     */
    private function grouped(array $rows, array $activities, bool $canViewGuest): array
    {
        $sessions = [];

        foreach ($rows as $row) {
            $facilityId = (int) $row->facilityId;
            [$startsAt, $endsAt] = explode('–', $row->time);
            $key = ActivityVanSessionData::keyOf($facilityId, $row->date, $startsAt, $endsAt);
            $sessions[$key] ??= new ActivityVanSessionData(
                key: $key,
                facilityId: $facilityId,
                activity: $activities[$facilityId],
                date: $row->date,
                startsAt: $startsAt,
                endsAt: $endsAt,
                activityGuide: $row->guide,
                bookings: [],
            );
            $sessions[$key]->bookings[] = ActivityVanBookingData::fromReportRow($row, $canViewGuest);
        }

        return array_values($sessions);
    }
}
