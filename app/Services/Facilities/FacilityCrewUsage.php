<?php

namespace App\Services\Facilities;

use App\Models\FacilityBoat;
use App\Models\FacilityGuide;
use App\Models\FacilitySlotCrew;
use App\Models\Property;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Property\PropertyToday;

/**
 * Reads which guides and boats are picked for a session from the business date on (today's date before go-live).
 * Such a session blocks Delete; past sessions do not. See docs/33-facilities/06-guides-and-boats.md.
 */
class FacilityCrewUsage
{
    public function __construct(private CurrentBusinessDate $businessDate, private PropertyToday $today) {}

    /**
     * Upcoming sessions per guide, keyed by guide id.
     *
     * @return array<int, int>
     */
    public function upcomingGuideCounts(Property $property): array
    {
        $counts = $this->counts($property, 'facility_guide_id');

        // A guide who is a session's boatman is in use too.
        foreach ($this->counts($property, 'facility_boatman_id') as $guideId => $sessions) {
            $counts[$guideId] = ($counts[$guideId] ?? 0) + $sessions;
        }

        return $counts;
    }

    /**
     * Upcoming sessions per boat, keyed by boat id.
     *
     * @return array<int, int>
     */
    public function upcomingBoatCounts(Property $property): array
    {
        return $this->counts($property, 'facility_boat_id');
    }

    public function guideHasUpcoming(FacilityGuide $guide): bool
    {
        return $this->upcoming($guide->property_id, 'facility_guide_id', $guide->id)
            || $this->upcoming($guide->property_id, 'facility_boatman_id', $guide->id);
    }

    public function boatHasUpcoming(FacilityBoat $boat): bool
    {
        return $this->upcoming($boat->property_id, 'facility_boat_id', $boat->id);
    }

    /**
     * @return array<int, int>
     */
    private function counts(Property $property, string $column): array
    {
        return FacilitySlotCrew::query()
            ->where('property_id', $property->id)
            ->whereNotNull($column)
            ->where('slot_date', '>=', $this->from($property))
            ->select($column)
            ->selectRaw('count(*) as sessions')
            ->groupBy($column)
            ->pluck('sessions', $column)
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    private function upcoming(int $propertyId, string $column, int $id): bool
    {
        return FacilitySlotCrew::query()
            ->where('property_id', $propertyId)
            ->where($column, $id)
            ->where('slot_date', '>=', $this->from(Property::query()->with('settings')->findOrFail($propertyId)))
            ->exists();
    }

    private function from(Property $property): string
    {
        return ($this->businessDate->date($property) ?? $this->today->date($property))->toDateString();
    }
}
