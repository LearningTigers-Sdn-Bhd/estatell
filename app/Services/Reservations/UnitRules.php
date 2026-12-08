<?php

namespace App\Services\Reservations;

use App\Enums\StayType;
use App\Enums\UnitStatus;
use App\Models\Property;
use App\Models\ReservationUnit;
use Illuminate\Database\Eloquent\Builder;

/**
 * The shared unit rules of the reservation list and the Guest list reports: Arriving, Departing, Staying and All. Each
 * returns the `reservation_units` of a property, or of several (a list of ids, for group mode), for a date range, without order or relations. The reports list the
 * units; the list groups them by reservation. Dates are `Y-m-d` and both ends are inclusive. A null end leaves that
 * side open. See docs/12-reservations/18-list-views.md.
 */
class UnitRules
{
    /**
     * Units that arrive in the range. Units that hold inventory count: Confirmed (still to arrive), Checked in and
     * Checked out. Cancelled and No-show units are left out because nobody arrives.
     *
     * @param  Property|list<int>  $properties
     * @return Builder<ReservationUnit>
     */
    public function arriving(Property|array $properties, ?string $from, ?string $to): Builder
    {
        return $this->onDates($this->holding($properties), 'arrival_date', $from, $to);
    }

    /**
     * Units that depart in the range. The same units count as for Arriving.
     *
     * @param  Property|list<int>  $properties
     * @return Builder<ReservationUnit>
     */
    public function departing(Property|array $properties, ?string $from, ?string $to): Builder
    {
        return $this->onDates($this->holding($properties), 'departure_date', $from, $to);
    }

    /**
     * Units that stay a night in the range, or a day use on a date in it. Only Checked in and Checked out units count,
     * so an expected or missed arrival is not staying. An early check-out moves the departure date, so the dates alone
     * give the nights that were stayed.
     *
     * @param  Property|list<int>  $properties
     * @return Builder<ReservationUnit>
     */
    public function staying(Property|array $properties, ?string $from, ?string $to): Builder
    {
        return $this->overlapping(
            ReservationUnit::query()
                ->whereIn('reservation_units.property_id', $this->ids($properties))
                ->whereIn('reservation_units.status', [UnitStatus::CheckedIn, UnitStatus::CheckedOut]),
            $from,
            $to,
        );
    }

    /**
     * Units of any status whose stay overlaps the range, by the same date rule as Staying.
     *
     * @param  Property|list<int>  $properties
     * @return Builder<ReservationUnit>
     */
    public function all(Property|array $properties, ?string $from, ?string $to): Builder
    {
        return $this->overlapping(ReservationUnit::query()->whereIn('reservation_units.property_id', $this->ids($properties)), $from, $to);
    }

    /**
     * @param  Property|list<int>  $properties
     * @return Builder<ReservationUnit>
     */
    private function holding(Property|array $properties): Builder
    {
        return ReservationUnit::query()
            ->whereIn('reservation_units.property_id', $this->ids($properties))
            ->whereIn('reservation_units.status', UnitStatus::holdingInventory());
    }

    /**
     * @param  Property|list<int>  $properties
     * @return list<int>
     */
    private function ids(Property|array $properties): array
    {
        return $properties instanceof Property ? [$properties->id] : $properties;
    }

    /**
     * @param  Builder<ReservationUnit>  $query
     * @return Builder<ReservationUnit>
     */
    private function onDates(Builder $query, string $column, ?string $from, ?string $to): Builder
    {
        return $query
            ->when($from !== null, fn (Builder $query) => $query->where('reservation_units.'.$column, '>=', $from))
            ->when($to !== null, fn (Builder $query) => $query->where('reservation_units.'.$column, '<=', $to));
    }

    /**
     * Arrival on or before the last date and departure after the first date, so the departure day is free. A day use
     * arrives and leaves on the same date, so it counts on that date.
     *
     * @param  Builder<ReservationUnit>  $query
     * @return Builder<ReservationUnit>
     */
    private function overlapping(Builder $query, ?string $from, ?string $to): Builder
    {
        return $query
            ->when($to !== null, fn (Builder $query) => $query->where('reservation_units.arrival_date', '<=', $to))
            ->when($from !== null, fn (Builder $query) => $query->where(fn (Builder $stay) => $stay
                ->where('reservation_units.departure_date', '>', $from)
                ->orWhere(fn (Builder $dayUse) => $dayUse
                    ->where('reservation_units.stay_type', StayType::DayUse->value)
                    ->where('reservation_units.arrival_date', '>=', $from))));
    }
}
