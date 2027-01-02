<?php

namespace App\Services\ExtraBeds;

use App\Models\ReservationUnit;
use App\Models\UnitExtraBed;

/**
 * The guests an extra bed lets a room take past its room type's limit, and the guests the room rate is quoted for.
 * Each bed allows one more guest, and the bed's price covers that guest, so the room rate stays at the limit. A room
 * within its limit is priced for all its guests. Expects or loads `roomType` and `childAges`.
 * See docs/39-extra-beds/01-overview.md#guests-over-the-room-limit.
 */
class ExtraBedParty
{
    /**
     * Whether the room, with its extra beds (or `$beds` of them), takes these guests.
     */
    public function fits(ReservationUnit $unit, int $adults, int $children, ?int $beds = null): bool
    {
        $over = max(0, $adults - $unit->roomType->max_adults) + max(0, $children - $unit->roomType->max_children);

        return $over === 0 || $over <= ($beds ?? $this->beds($unit));
    }

    /**
     * The guests the room rate is quoted for: the given ones, or the unit's own. The guests past the limit that extra
     * beds cover are left out, adults first, then the oldest children.
     *
     * @param  list<int>|null  $childAges
     * @return array{adults: int, childAges: list<int>}
     */
    public function priced(ReservationUnit $unit, ?int $adults = null, ?array $childAges = null): array
    {
        $adults ??= $unit->adults;
        $childAges ??= array_values($unit->childAges()->pluck('age')->map(fn (mixed $age): int => (int) $age)->all());
        $overAdults = max(0, $adults - $unit->roomType->max_adults);
        $overChildren = max(0, count($childAges) - $unit->roomType->max_children);

        if ($overAdults + $overChildren === 0) {
            return ['adults' => $adults, 'childAges' => $childAges];
        }

        $beds = $this->beds($unit);
        $coveredAdults = min($overAdults, $beds);
        $coveredChildren = min($overChildren, $beds - $coveredAdults);

        if ($coveredChildren > 0) {
            sort($childAges);
            $childAges = array_slice($childAges, 0, count($childAges) - $coveredChildren);
        }

        return ['adults' => $adults - $coveredAdults, 'childAges' => $childAges];
    }

    /**
     * The most extra beds in the room on one night. Two beds one after the other are one bed.
     */
    public function beds(ReservationUnit $unit, ?int $exceptId = null): int
    {
        $beds = $unit->extraBeds()->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))->get();

        return (int) $beds->max(fn (UnitExtraBed $first): int => $beds
            ->filter(fn (UnitExtraBed $bed): bool => $bed->starts_on->lte($first->starts_on) && $bed->ends_on->gt($first->starts_on))
            ->count());
    }
}
