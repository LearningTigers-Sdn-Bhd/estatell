<?php

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Services\Reservations\UnitRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * The reservation units that stayed in a date range, for the Non-national guests and Police reports: the Staying rule
 * of `UnitRules`, with the reservation, booker and occupants loaded.
 */
class StayUnits
{
    public function __construct(private UnitRules $unitRules) {}

    /**
     * @param  list<int|string>|null  $unitIds  Only these units, when given.
     * @return EloquentCollection<int, ReservationUnit> With the reservation, its booker and the occupants loaded, in unit id order.
     */
    public function between(Property $property, ReportFilters $filters, ?array $unitIds = null): Collection
    {
        return $this->unitRules->staying($property, $filters->from, $filters->to)
            ->when($unitIds !== null, fn (Builder $query) => $query->whereIn('id', $unitIds))
            ->with(['reservation.booker', 'guests.guest'])
            ->orderBy('id')
            ->get();
    }

    /**
     * The nights of the stay that fall inside the range: the arrival night up to the night before departure.
     */
    public function nightsInRange(ReservationUnit $unit, ReportFilters $filters): int
    {
        $first = CarbonImmutable::parse($unit->arrival_date->toDateString())->max(CarbonImmutable::parse($filters->from));
        $end = CarbonImmutable::parse($unit->departure_date->toDateString())->min(CarbonImmutable::parse($filters->to)->addDay());

        return max(0, (int) $first->diffInDays($end));
    }
}
