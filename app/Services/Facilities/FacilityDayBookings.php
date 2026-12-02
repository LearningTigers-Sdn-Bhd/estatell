<?php

namespace App\Services\Facilities;

use App\Data\Facilities\ActivitySlotData;
use App\Data\Facilities\FacilityDaySessionData;
use App\Data\Reports\FacilityBookingRow;
use App\Data\Reports\ReportFilters;
use App\Enums\FacilityKind;
use App\Models\Facility;
use App\Services\Reports\FacilityBookingsReport;
use Carbon\CarbonImmutable;

/**
 * The Timeline's day Sheet for one activity or facility on one date. An activity gets one table for each session of
 * the day, in time order, including sessions no one has booked. A facility has no sessions, so it gets one table of
 * the day's bookings by start time. The rows are the Facility bookings report's Tentative and Confirmed rows, so the
 * Sheet, the Session Sheet and the report never differ. See docs/33-facilities/05-timeline-and-report.md#day-sheet.
 */
class FacilityDayBookings
{
    public function __construct(private ActivityRunSheet $runSheet, private FacilityBookingsReport $report) {}

    /**
     * @return list<FacilityDaySessionData>
     */
    public function for(Facility $facility, CarbonImmutable $date): array
    {
        $property = $facility->property;
        $day = $date->toDateString();
        $rows = $this->report->rows($property, new ReportFilters($day, $day, facilityIds: [$facility->id]));

        if ($facility->kind !== FacilityKind::Activity) {
            return [FacilityDaySessionData::forFacility($facility, $rows)];
        }

        $slots = array_filter(
            $this->runSheet->slots($property, $date),
            fn (ActivitySlotData $slot): bool => $slot->facilityId === $facility->id,
        );

        return array_values(array_map(
            fn (ActivitySlotData $slot): FacilityDaySessionData => FacilityDaySessionData::forSession($slot, array_values(array_filter(
                $rows,
                fn (FacilityBookingRow $row): bool => $row->time === "{$slot->startsAt}–{$slot->endsAt}",
            ))),
            $slots,
        ));
    }
}
