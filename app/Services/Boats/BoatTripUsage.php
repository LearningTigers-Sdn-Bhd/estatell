<?php

namespace App\Services\Boats;

use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Enums\UnitStatus;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Models\TransportDeparture;
use App\Models\UnitTransportLeg;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Property\PropertyToday;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads which unit trips use a departure. Reads only; the Actions decide what to do with the answers.
 */
class BoatTripUsage
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
    ) {}

    /** The business date upcoming trips are judged against: the open business date, or today at the property. */
    public function businessDate(Property $property): CarbonImmutable
    {
        return $this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property);
    }

    /** Whether any trip of any status uses the departure. */
    public function isUsed(TransportDeparture $boatDeparture): bool
    {
        return UnitTransportLeg::query()->ofMode(TransportMode::Boat)->where('transport_departure_id', $boatDeparture->id)->exists();
    }

    /**
     * The units with an upcoming trip on the departure: a unit status the trip direction accepts, and a stay date (the
     * arrival for Boat in, the departure for Boat out) on or after the business date. Oldest unit first. Pass `$lock`
     * inside a transaction to hold the unit rows.
     *
     * @return EloquentCollection<int, ReservationUnit>
     */
    public function upcomingUnits(TransportDeparture $boatDeparture, CarbonImmutable $businessDate, bool $lock = false): Collection
    {
        $query = ReservationUnit::query()
            ->select(['id', 'reservation_id'])
            ->whereIn('id', UnitTransportLeg::query()->ofMode(TransportMode::Boat)
                ->select('reservation_unit_id')
                ->where('transport_departure_id', $boatDeparture->id)
                ->where('direction', $boatDeparture->direction->value)
                ->whereNotExists($this->sailingWithOwnTime($boatDeparture)))
            ->whereIn('status', array_map(fn ($status): string => $status->value, $boatDeparture->direction->unitStatuses()))
            ->whereDate($boatDeparture->direction->tripDateColumn(), '>=', $businessDate->toDateString())
            ->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    /**
     * The trips whose sailing has a time of its own keep it when the timetable changes, so they are not "upcoming" for a
     * time move. A trip is on the sailing it was moved to, else on the main sailing (the lowest id) of its departure and
     * date. See docs/24-transportation/04-sailings.md#times.
     *
     * @return Closure(Builder): void
     */
    private function sailingWithOwnTime(TransportDeparture $boatDeparture): Closure
    {
        $timeColumn = $boatDeparture->direction === TransportDirection::In ? 'arrives_at' : 'leaves_at';
        $dateColumn = $boatDeparture->direction->tripDateColumn();

        return function ($query) use ($timeColumn, $dateColumn): void {
            $query->selectRaw('1')
                ->from('transport_runs as own_time')
                ->whereColumn('own_time.transport_departure_id', 'unit_transport_legs.transport_departure_id')
                ->whereNotNull("own_time.{$timeColumn}")
                ->whereRaw("own_time.date = (select unit_date.{$dateColumn} from reservation_units as unit_date where unit_date.id = unit_transport_legs.reservation_unit_id)")
                ->where(function ($on) {
                    $on->whereColumn('own_time.id', 'unit_transport_legs.transport_run_id')
                        ->orWhere(function ($main) {
                            $main->whereNull('unit_transport_legs.transport_run_id')
                                ->whereRaw('own_time.id = (select min(first_sailing.id) from transport_runs as first_sailing where first_sailing.transport_departure_id = own_time.transport_departure_id and first_sailing.date = own_time.date)');
                        });
                });
        };
    }

    /** How many distinct reservations the upcoming units belong to. Used for "5 upcoming bookings". */
    public function upcomingBookingCount(TransportDeparture $boatDeparture, CarbonImmutable $businessDate): int
    {
        return $this->upcomingUnits($boatDeparture, $businessDate)->pluck('reservation_id')->unique()->count();
    }

    /**
     * Upcoming bookings by departure id, for the whole property, in one grouped query per direction. Same definition as
     * `upcomingUnits()`: a trip on the departure, a unit status the direction accepts, and a stay date on or after the
     * business date. Counts distinct reservations.
     *
     * @return array<int, int>
     */
    public function upcomingBookingCounts(Property $property, CarbonImmutable $businessDate): array
    {
        $counts = [];

        foreach (TransportDirection::cases() as $direction) {
            $rows = DB::table('unit_transport_legs')
                ->join('reservation_units', 'reservation_units.id', '=', 'unit_transport_legs.reservation_unit_id')
                ->where('unit_transport_legs.property_id', $property->id)
                ->where('unit_transport_legs.direction', $direction->value)
                ->whereNotNull('unit_transport_legs.transport_departure_id')
                ->whereIn('reservation_units.status', array_map(fn (UnitStatus $status): string => $status->value, $direction->unitStatuses()))
                ->whereDate("reservation_units.{$direction->tripDateColumn()}", '>=', $businessDate->toDateString())
                ->groupBy('unit_transport_legs.transport_departure_id')
                ->selectRaw('unit_transport_legs.transport_departure_id, count(distinct reservation_units.reservation_id) as bookings')
                ->pluck('bookings', 'transport_departure_id');

            foreach ($rows as $departureId => $bookings) {
                $counts[(int) $departureId] = (int) $bookings;
            }
        }

        return $counts;
    }
}
