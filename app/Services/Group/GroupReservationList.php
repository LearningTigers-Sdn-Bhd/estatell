<?php

namespace App\Services\Group;

use App\Data\Group\GroupReservationScreen;
use App\Data\Reservations\ReservationListFiltersData;
use App\Data\Reservations\ReservationListScope;
use App\Enums\BuiltinReservationView;
use App\Enums\ReservationGrouping;
use App\Enums\ReservationViewRule;
use App\Models\Property;
use App\Models\ReservationView;
use App\Services\Reservations\ReservationDirectory;
use App\Services\Reservations\ReservationViews;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * Group › Reservations: the reservations list of the property, over every property whose role shows reservations. The
 * built-in views are the tabs (no saved views); the filters, rules and sort are the property list's. `filter[property]`
 * narrows the list to one property, which brings back its Source, Company, Sales person and Segment filters. The list
 * is grouped by property unless `group_by` says otherwise. Relative
 * dates follow each property's own business date; a picked day or date range is the same everywhere. Reads only. See
 * docs/12-reservations/18-list-views.md#phase-5-group-mode.
 */
class GroupReservationList
{
    public function __construct(
        private ReservationDirectory $directory,
        private ReservationViews $views,
        private GroupReservations $reservations,
    ) {}

    /**
     * The list as the request opens it, for the page and its exports. With no property listed (no role shows
     * reservations) the dates are read with the group's first property and the list is empty.
     *
     * @param  Collection<int, Property>  $properties  The group's properties the user may open.
     */
    public function screen(Request $request, Collection $properties): GroupReservationScreen
    {
        [$visible, $guests, $leftOut] = $this->reservations->scope($request->user(), $properties);
        $visible = $visible->load('settings')->sortBy('name')->values();
        $picked = $this->picked($visible, $request);
        $listed = $picked === null ? $visible : $visible->where('id', $picked->id)->values();
        $first = $listed->first() ?? $properties->firstOrFail();
        $businessDates = $this->businessDates($listed);
        $businessDate = $businessDates[$first->id] ?? $this->directory->defaultStayFrom($first);
        $views = $this->views();
        $open = $this->views->open($views, $request);
        $filters = $this->filters($first, $request, $open, $businessDate, $picked !== null);

        return new GroupReservationScreen(
            visible: $visible,
            guests: $guests,
            leftOut: $leftOut,
            picked: $picked,
            listed: $listed,
            first: $first,
            businessDates: $businessDates,
            businessDate: $businessDate,
            views: $views,
            open: $open,
            filters: $filters,
            scope: $this->scope($listed, $businessDates, $businessDate, $filters, $request, $guests),
        );
    }

    /**
     * The built-in views, in code order, as their code defaults grouped by property.
     *
     * @return list<ReservationView>
     */
    public function views(): array
    {
        return array_map(
            function (BuiltinReservationView $builtin, int $position): ReservationView {
                $view = $this->views->codeDefault($builtin, $position);
                $view->group_by = ReservationGrouping::Property;

                return $view;
            },
            BuiltinReservationView::cases(),
            array_keys(BuiltinReservationView::cases()),
        );
    }

    /**
     * The property of `filter[property]` among those shown, or null for every property.
     *
     * @param  Collection<int, Property>  $properties
     */
    public function picked(Collection $properties, Request $request): ?Property
    {
        $code = $request->input('filter.property');

        return is_string($code) ? $properties->firstWhere('code', $code) : null;
    }

    /**
     * The business date of each property (today before it goes live), by property id.
     *
     * @param  Collection<int, Property>  $properties
     * @return array<int, CarbonImmutable>
     */
    public function businessDates(Collection $properties): array
    {
        return $properties->mapWithKeys(fn (Property $property): array => [$property->id => $this->directory->defaultStayFrom($property)])->all();
    }

    /**
     * The filters of a view, read with the business date of the first property. With every property listed, the
     * sources, companies, sales people and segments are cleared: their values belong to one property. A search on a
     * view's own dates looks at every date on the All rule, so an owner finds a guest without knowing when they stay.
     */
    public function filters(Property $first, Request $request, ReservationView $view, CarbonImmutable $businessDate, bool $oneProperty, bool $withStatuses = true): ReservationListFiltersData
    {
        $filters = clone $this->directory->filters($first, $request, $view, $withStatuses, $businessDate);

        if ($filters->search !== null && $filters->stayMode === 'default' && $view->rule === ReservationViewRule::All) {
            $filters->stayMode = ReservationDirectory::STAY_ALL;
            $filters->stayFrom = null;
            $filters->stayTo = null;
        }

        if (! $oneProperty) {
            $filters->sources = [];
            $filters->companies = [];
            $filters->salesPeople = [];
            $filters->marketSegments = [];
        }

        return $filters;
    }

    /**
     * The properties as one list. While the view's dates are relative (no picked day or dates), each property moves
     * them by the days its business date is after the first property's. A name search looks only where the role
     * shows guests.
     *
     * @param  Collection<int, Property>  $properties
     * @param  array<int, CarbonImmutable>  $businessDates  By property id.
     * @param  CarbonImmutable  $first  The business date the filters were read with.
     * @param  array<int, bool>  $guests  Whether the role shows guests, by property id.
     */
    public function scope(Collection $properties, array $businessDates, CarbonImmutable $first, ReservationListFiltersData $filters, Request $request, array $guests): ReservationListScope
    {
        $relative = $filters->rule->movement() === null ? $filters->stayMode === 'default' : $this->directory->day($request) === null;
        $shifts = $relative
            ? array_map(fn (CarbonImmutable $date): int => (int) $first->diffInDays($date), $businessDates)
            : [];

        return ReservationListScope::properties($properties, $shifts, array_keys(array_filter($guests)));
    }
}
