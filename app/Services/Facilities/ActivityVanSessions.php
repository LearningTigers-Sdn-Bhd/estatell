<?php

namespace App\Services\Facilities;

use App\Data\Facilities\ActivityVanBookingData;
use App\Data\Facilities\ActivityVanSessionData;
use App\Data\Reports\FacilityBookingRow;
use App\Data\Reports\ReportFilters;
use App\Enums\FacilityKind;
use App\Models\Facility;
use App\Models\FacilityBooking;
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
     * @return list<ActivityVanSessionData>
     */
    public function sessions(Property $property, CarbonImmutable $from, CarbonImmutable $to, bool $canViewGuest): array
    {
        $facilities = Facility::query()
            ->where('property_id', $property->id)
            ->where('kind', FacilityKind::Activity)
            ->where('needs_van', true)
            ->pluck('name', 'id');

        if ($facilities->isEmpty()) {
            return [];
        }

        $rows = $this->report->rows($property, new ReportFilters($from->toDateString(), $to->toDateString(), facilityIds: array_values(array_map(intval(...), $facilities->keys()->all()))));
        $facilityOf = FacilityBooking::query()
            ->whereKey(array_map(fn (FacilityBookingRow $row): int => $row->key, $rows))
            ->pluck('facility_id', 'id');
        $sessions = [];

        foreach ($rows as $row) {
            $facilityId = (int) $facilityOf[$row->key];
            [$startsAt, $endsAt] = explode('–', $row->time);
            $key = "{$facilityId}.{$row->date}.{$startsAt}-{$endsAt}";
            $sessions[$key] ??= [
                'facilityId' => $facilityId,
                'date' => $row->date,
                'startsAt' => $startsAt,
                'endsAt' => $endsAt,
                'guide' => $row->guide,
                'bookings' => [],
            ];
            $sessions[$key]['bookings'][] = ActivityVanBookingData::fromReportRow($row, $canViewGuest);
        }

        uasort($sessions, fn (array $a, array $b): int => [$a['date'], $a['startsAt'], $facilities[$a['facilityId']]] <=> [$b['date'], $b['startsAt'], $facilities[$b['facilityId']]]);

        return array_map(fn (array $session, string $key): ActivityVanSessionData => new ActivityVanSessionData(
            key: $key,
            facilityId: $session['facilityId'],
            activity: (string) $facilities[$session['facilityId']],
            date: $session['date'],
            startsAt: $session['startsAt'],
            endsAt: $session['endsAt'],
            activityGuide: $session['guide'],
            bookings: $session['bookings'],
        ), array_values($sessions), array_keys($sessions));
    }

    /**
     * The booked session of an activity that needs a van on the date at the times (`H:i`), or null when there is none.
     */
    public function find(Property $property, int $facilityId, CarbonImmutable $date, string $startsAt, string $endsAt): ?ActivityVanSessionData
    {
        foreach ($this->sessions($property, $date, $date, false) as $session) {
            if ($session->facilityId === $facilityId && $session->startsAt === $startsAt && $session->endsAt === $endsAt) {
                return $session;
            }
        }

        return null;
    }
}
