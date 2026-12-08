<?php

namespace App\Data\Group;

use App\Data\Reservations\ReservationListFiltersData;
use App\Data\Reservations\ReservationListScope;
use App\Models\Property;
use App\Models\ReservationView;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Group › Reservations as the request opens it: the properties shown, the open tab, its filters and the scope of the
 * list query. The page and its exports read the same screen, so the files keep the rows on screen. Built by
 * `GroupReservationList::screen()`.
 */
final readonly class GroupReservationScreen
{
    /**
     * @param  Collection<int, Property>  $visible  The properties whose role shows reservations, by name, with settings.
     * @param  array<int, bool>  $guests  Whether the role shows guest names, by property id.
     * @param  list<string>  $leftOut  The names of the properties whose role does not show reservations.
     * @param  Property|null  $picked  The property of `filter[property]`, or null for every property.
     * @param  Collection<int, Property>  $listed  The properties listed: the picked one, or every visible one.
     * @param  Property  $first  The first property listed; the filters are read with its business date.
     * @param  array<int, CarbonImmutable>  $businessDates  By property id.
     * @param  list<ReservationView>  $views  The built-in views (the tabs).
     */
    public function __construct(
        public Collection $visible,
        public array $guests,
        public array $leftOut,
        public ?Property $picked,
        public Collection $listed,
        public Property $first,
        public array $businessDates,
        public CarbonImmutable $businessDate,
        public array $views,
        public ReservationView $open,
        public ReservationListFiltersData $filters,
        public ReservationListScope $scope,
    ) {}

    /**
     * Whether the list moves relative dates by each property's business date.
     */
    public function shiftsDates(): bool
    {
        return count($this->scope->byShift()) > 1;
    }
}
