<?php

namespace App\Services\Transportation;

use App\Models\Property;
use App\Models\TransportCrewMember;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Property\PropertyToday;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reads which crew members are on a trip (run) from the business date on (today's date before go-live) that is not
 * cancelled. Such a trip blocks Delete; past and cancelled trips do not. Departure default crew does not count: Delete
 * takes the person off those. See docs/24-transportation/05-vehicles-crew.md#crew.
 */
class TransportCrewUsage
{
    public function __construct(private CurrentBusinessDate $businessDate, private PropertyToday $today) {}

    /**
     * Upcoming trips per crew member, keyed by crew id.
     *
     * @return array<int, int>
     */
    public function upcomingCounts(Property $property): array
    {
        return $this->upcomingRuns($property)
            ->selectRaw('transport_run_crew.transport_crew_id as crew_id, count(*) as runs')
            ->groupBy('transport_run_crew.transport_crew_id')
            ->pluck('runs', 'crew_id')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    public function hasUpcoming(TransportCrewMember $crewMember): bool
    {
        $property = Property::query()->with('settings')->findOrFail($crewMember->property_id);

        return $this->upcomingRuns($property)->where('transport_run_crew.transport_crew_id', $crewMember->id)->exists();
    }

    private function upcomingRuns(Property $property): Builder
    {
        $from = ($this->businessDate->date($property) ?? $this->today->date($property))->toDateString();

        return DB::table('transport_run_crew')
            ->join('transport_runs', 'transport_runs.id', '=', 'transport_run_crew.transport_run_id')
            ->where('transport_runs.property_id', $property->id)
            ->where('transport_runs.date', '>=', $from)
            ->whereNull('transport_runs.cancelled_at');
    }
}
