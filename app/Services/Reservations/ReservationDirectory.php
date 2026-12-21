<?php

namespace App\Services\Reservations;

use App\Data\Reservations\ReservationGroupData;
use App\Data\Reservations\ReservationListFiltersData;
use App\Data\Reservations\ReservationListScope;
use App\Enums\BuiltinReservationView;
use App\Enums\RemarkKind;
use App\Enums\ReservationGrouping;
use App\Enums\ReservationStatus;
use App\Enums\ReservationViewRule;
use App\Enums\TransportMode;
use App\Enums\UnitMovement;
use App\Enums\UnitStatus;
use App\Features\Transportation;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\ReservationView;
use App\Models\ReservationViewRemarkKind;
use App\Models\ReservationViewStatus;
use App\Models\UnitGuest;
use App\Services\Guests\GuestMatcher;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Property\PropertyToday;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * The reservation list of one property, or of several in group mode (`ReservationListScope`): the open saved view with the search, filters and sort of the URL, pagination
 * and counts.
 *
 * Each row carries the dates, unit counts and occupancy of the units that hold inventory (dates fall back to all units
 * when none does), from one grouped sub-query, and the money figures of `ReservationMoney`, joined once. See docs/12-reservations/06-reservation-page.md.
 */
class ReservationDirectory
{
    public const int PER_PAGE = 24;

    public const string STAY_ALL = 'all';

    /**
     * The Everyone mode of the Arrivals and Departures rules (`filter[movement]=all`): every unit arriving or departing
     * on the date, done or not. To do keeps the units still to make the move.
     */
    public const string MOVEMENT_EVERYONE = 'all';

    /**
     * To do where the open view saves Everyone (`filter[movement]=todo`).
     */
    public const string MOVEMENT_TO_DO = 'todo';

    /**
     * A filter cleared where the open view sets one (`filter[source]=any`, as for every tick list).
     */
    public const string ANY = 'any';

    /**
     * Sort names and the column each one sorts by.
     */
    private const array SORTS = [
        'arrival' => 'stay.first_arrival',
        'departure' => 'stay.last_departure',
        'reference' => 'reservations.reference',
        'total' => 'stay_total',
        'balance' => 'coalesce(ledger.balance, 0)',
        'booked' => 'reservations.created_at',
    ];

    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
        private GuestMatcher $guestMatcher,
        private UnitRules $unitRules,
        private ReservationMoney $money,
        private ReservationViews $views,
        private ReservationGroups $groups,
        private ReservationRoomRows $roomRows,
    ) {}

    /**
     * The fields of the Sort menu, each with the words of its two directions. The URL value is the field
     * (`arrival`) or, for the second direction, the field with a minus (`-arrival`).
     *
     * @return list<array{value: string, label: string, ascending: string, descending: string}>
     */
    public function sortOptions(): array
    {
        return [
            ['value' => 'arrival', 'label' => __('Arrival'), 'ascending' => __('Earliest first'), 'descending' => __('Latest first')],
            ['value' => 'departure', 'label' => __('Departure'), 'ascending' => __('Earliest first'), 'descending' => __('Latest first')],
            ['value' => 'reference', 'label' => __('Reference'), 'ascending' => __('A to Z'), 'descending' => __('Z to A')],
            ['value' => 'total', 'label' => __('Total'), 'ascending' => __('Lowest first'), 'descending' => __('Highest first')],
            ['value' => 'balance', 'label' => __('Balance'), 'ascending' => __('Lowest first'), 'descending' => __('Highest first')],
            ['value' => 'booked', 'label' => __('Booked'), 'ascending' => __('Oldest first'), 'descending' => __('Newest first')],
        ];
    }

    /**
     * The business date, or today before the property goes live. View dates count from it.
     */
    public function defaultStayFrom(Property $property): CarbonImmutable
    {
        return $this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property);
    }

    /**
     * The stay filter of the request for the open view. `mode` is `default` (the view's own dates), `all` or `custom`.
     * A custom value is `from_to`, and either date may be empty. The view's dates are "business date + offset" for its
     * span, open-ended without one; a view with no offset has all dates.
     *
     * @return array{mode: 'default'|'all'|'custom', from: ?string, to: ?string}
     */
    public function stay(Property $property, Request $request, ReservationView $view, ?CarbonImmutable $businessDate = null): array
    {
        $value = $request->input('filter.stay');
        $from = $view->date_offset_days === null ? null : ($businessDate ?? $this->defaultStayFrom($property))->addDays($view->date_offset_days);
        $default = [
            'mode' => 'default',
            'from' => $from?->toDateString(),
            'to' => $from === null || $view->date_span_days === null ? null : $from->addDays($view->date_span_days - 1)->toDateString(),
        ];

        if (! is_string($value) || $value === '') {
            return $default;
        }

        if ($value === self::STAY_ALL) {
            return ['mode' => 'all', 'from' => null, 'to' => null];
        }

        if (preg_match('/^(\d{4}-\d{2}-\d{2})?_(\d{4}-\d{2}-\d{2})?$/', $value, $match) !== 1 || (($match[1] ?? null) === '' && ($match[2] ?? '') === '')) {
            return $default;
        }

        return ['mode' => 'custom', 'from' => ($match[1] ?? '') ?: null, 'to' => ($match[2] ?? '') ?: null];
    }

    /**
     * The one date of an Arrivals or Departures view: `filter[day]`, or the business date plus the view's offset.
     */
    public function movementDate(Property $property, Request $request, ReservationView $view, ?CarbonImmutable $businessDate = null): CarbonImmutable
    {
        $day = $this->day($request);

        return $day === null ? ($businessDate ?? $this->defaultStayFrom($property))->addDays($view->date_offset_days ?? 0) : CarbonImmutable::parse($day);
    }

    /**
     * The day picked for the Arrivals and Departures views, from `filter[day]` (`Y-m-d`). Null without one, or for a value
     * that is not a date.
     */
    public function day(Request $request): ?string
    {
        $value = $request->input('filter.day');

        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match) === 1 && checkdate((int) $match[2], (int) $match[3], (int) $match[1])
            ? $value
            : null;
    }

    /**
     * The money figures of one reservation, from `ReservationMoney` like the list: the room total, what was paid, what
     * is billed to a company and the balance, as decimal strings.
     *
     * @return array{total: string, paid: string, billed: string, balance: string}
     */
    public function money(Reservation $reservation): array
    {
        $figures = $this->money->forReservations([$reservation->id])[$reservation->id];

        return [
            'total' => $figures['room_total'],
            'paid' => $figures['paid'],
            'billed' => $figures['billed'],
            'balance' => $figures['balance'],
        ];
    }

    /**
     * One page of the list, sorted by its group first. Grouped by a room field, each row is a reservation with one of its
     * rooms (`ReservationRoomRows`), so a reservation can have more than one. Without `$filters`, those of the request's open view. `filter[property]`
     * is group mode's (`GroupReservationList`); the scope already holds it.
     *
     * @return LengthAwarePaginator<int, Reservation>
     */
    public function paginate(Property|ReservationListScope $scope, Request $request, ?ReservationListFiltersData $filters = null): LengthAwarePaginator
    {
        $scope = ReservationListScope::of($scope);
        $filters ??= $this->filters($scope->properties[0], $request);
        $query = $this->query($scope, $filters);
        $listsRooms = $filters->groupBy->listsRooms();

        if ($listsRooms) {
            $this->joinRooms($query, $scope, $filters);
            $this->roomRows->select($query);
        }

        $this->groups->order($query, $filters, count($scope->properties) > 1);
        $this->orderBySort($query, $filters);

        return QueryBuilder::for($query, $request)
            ->allowedFilters(...array_map(
                fn (string $name): AllowedFilter => AllowedFilter::callback($name, fn () => null),
                ['tab', 'status', 'statuses', 'source', 'company', 'sales_person', 'segment', 'search', 'remark', 'stay', 'movement', 'day', 'property'],
            ))
            ->orderBy('reservations.id')
            ->when($listsRooms, fn ($rows) => $rows->orderBy('room_unit.id'))
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * The headings of a page of the list, or none when the list is not grouped. One query for the counts.
     *
     * @param  LengthAwarePaginator<int, Reservation>  $page  From `paginate()` with the same filters.
     * @return list<ReservationGroupData>
     */
    public function groupHeadings(Property|ReservationListScope $scope, ReservationListFiltersData $filters, LengthAwarePaginator $page): array
    {
        return $this->headingsFor(ReservationListScope::of($scope), $filters, $page->getCollection(), ($page->currentPage() - 1) * $page->perPage());
    }

    /**
     * The headings of every row of the Reservations report, or none when the list is not grouped. One query for the counts.
     *
     * @param  Collection<int, Reservation>  $rows  From `all()` with the same filters.
     * @return list<ReservationGroupData>
     */
    public function allGroupHeadings(Property|ReservationListScope $scope, ReservationListFiltersData $filters, Collection $rows): array
    {
        return $this->headingsFor(ReservationListScope::of($scope), $filters, $rows, 0);
    }

    /**
     * Every row of the filters, for the Reservations report: the same rows as the list page, in the same order, with no
     * pages. Grouped by a room field, one row per room, like `paginate()`. `$ids` keeps only those reservations (the
     * rows ticked for an export), each with all its rooms. `$limit` keeps only the first rows.
     *
     * @param  list<int>|null  $ids  Reservation ids; null for every reservation of the filters.
     * @return EloquentCollection<int, Reservation>
     */
    public function all(Property|ReservationListScope $scope, ReservationListFiltersData $filters, ?int $limit = null, ?array $ids = null): EloquentCollection
    {
        $scope = ReservationListScope::of($scope);
        $query = $this->query($scope, $filters)
            ->when($ids !== null, fn (Builder $rows) => $rows->whereIn('reservations.id', $ids));
        $listsRooms = $filters->groupBy->listsRooms();

        if ($listsRooms) {
            $this->joinRooms($query, $scope, $filters);
            $this->roomRows->select($query);
        }

        $this->groups->order($query, $filters, count($scope->properties) > 1);
        $this->orderBySort($query, $filters);

        return $query
            ->orderBy('reservations.id')
            ->when($listsRooms, fn (Builder $rows) => $rows->orderBy('room_unit.id'))
            ->when($limit !== null, fn (Builder $rows) => $rows->limit((int) $limit))
            ->get();
    }

    /**
     * @param  Collection<int, Reservation>  $rows  Sorted by `groups->order()`.
     * @param  int  $offset  How many rows come before `$rows`.
     * @return list<ReservationGroupData>
     */
    private function headingsFor(ReservationListScope $scope, ReservationListFiltersData $filters, Collection $rows, int $offset): array
    {
        if ($filters->groupBy === ReservationGrouping::None || $rows->isEmpty()) {
            return [];
        }

        $query = $this->base($scope);
        $this->apply($query, $scope, $filters);
        $this->joinRooms($query, $scope, $filters);

        return $this->groups->headings($filters->groupBy, $this->groups->totals($query, $filters, count($scope->properties) > 1), $rows, $offset);
    }

    /**
     * The filters and sort of a view with the request's, read once. The view's values are the defaults and a URL value
     * replaces one: `any` clears a filter the view sets, `filter[movement]=todo` turns its Everyone off. Without
     * `$view`, the request's open view. `$withStatuses` false skips the URL's Status filter, for the count of a tab that
     * is not open. `$businessDate` is `defaultStayFrom()` when the caller has read it, so a page with many views
     * reads it once. An unknown sort or `group_by` falls back to the view's; so does Property, which only a group-mode
     * view has.
     */
    public function filters(Property $property, Request $request, ?ReservationView $view = null, bool $withStatuses = true, ?CarbonImmutable $businessDate = null): ReservationListFiltersData
    {
        $view ??= $this->openView($property, $request);
        $search = $request->input('filter.search');
        $sort = $request->input('sort');
        $groupBy = $request->input('group_by');
        $movement = $view->rule->movement();

        if ($movement === null) {
            $stay = $this->stay($property, $request, $view, $businessDate);
        } else {
            $date = $this->movementDate($property, $request, $view, $businessDate)->toDateString();
            $stay = ['mode' => 'custom', 'from' => $date, 'to' => $date];
        }

        return new ReservationListFiltersData(
            rule: $view->rule,
            statuses: $withStatuses ? $this->statuses($request, $view) : $this->viewStatuses($view),
            sources: $this->pickedIds($request, 'source', $view->bookingSources),
            companies: $this->pickedIds($request, 'company', $view->companies),
            salesPeople: $this->pickedIds($request, 'sales_person', $view->salesPeople),
            marketSegments: $this->pickedIds($request, 'segment', $view->marketSegments),
            search: is_string($search) && trim($search) !== '' ? trim($search) : null,
            remarks: $this->remarks($request, $view),
            stayMode: $stay['mode'],
            stayFrom: $stay['from'],
            stayTo: $stay['to'],
            everyone: $this->everyone($request, $view),
            sort: is_string($sort) && isset(self::SORTS[ltrim($sort, '-')]) ? $sort : (isset(self::SORTS[ltrim($view->sort, '-')]) ? $view->sort : 'arrival'),
            groupBy: $this->grouping($groupBy) ?? $view->group_by,
        );
    }

    /**
     * The grouping of `group_by`, or null for an unknown value or Property: a property's list is one property.
     */
    private function grouping(mixed $value): ?ReservationGrouping
    {
        $grouping = is_string($value) ? ReservationGrouping::tryFrom($value) : null;

        return $grouping === ReservationGrouping::Property ? null : $grouping;
    }

    /**
     * The open view of the request among the property's views.
     */
    public function openView(Property $property, Request $request): ReservationView
    {
        return $this->views->open($this->views->all($property), $request);
    }

    /**
     * How many reservations the filters keep.
     */
    public function count(Property|ReservationListScope $scope, ReservationListFiltersData $filters): int
    {
        $scope = ReservationListScope::of($scope);
        $query = $this->base($scope);
        $this->apply($query, $scope, $filters);

        return $query->count();
    }

    /**
     * The list query of the filters, with its aggregate columns and the relations of every list field, without sort or page.
     *
     * @return Builder<Reservation>
     */
    private function query(ReservationListScope $scope, ReservationListFiltersData $filters): Builder
    {
        $query = $this->base($scope)->select([
            'reservations.*',
            'stay.first_arrival',
            'stay.last_departure',
            'stay.live_units',
            'stay.all_units',
            'stay.adults',
            'stay.children',
            ...$this->money->columns(),
        ]);

        $this->apply($query, $scope, $filters);

        return $query
            ->with(['booker', 'bookingSource.media', 'bookingSource.otaChannel.media', 'remarks', 'company', 'salesPerson', 'marketSegment'])
            ->with(['units' => fn ($units) => $units->orderBy('id'), 'units.roomType', 'units.remarks', 'units.dayUse', 'units.ratePlan.inclusions.mealPeriod'])
            ->when(array_any($scope->properties, fn (Property $property): bool => Transportation::allows($property, TransportMode::Boat)), fn (Builder $query) => $query->with('units.boatTrips'));
    }

    /**
     * The rule of the filters, then the ticked sources, companies, sales people and segments, search and remarks. All keeps the stay range and the Status filter; In
     * house keeps units staying in the range; Arrivals and Departures keep units moving on the one date. A group counts once.
     *
     * @param  Builder<Reservation>  $query
     */
    private function apply(Builder $query, ReservationListScope $scope, ReservationListFiltersData $filters): void
    {
        $this->eachShift($query, $scope, $filters, function (Builder $part, array $properties, ReservationListFiltersData $dated): void {
            $units = $this->ruleUnits($properties, $dated);

            if ($units === null) {
                $this->applyStay($part, ['mode' => $dated->stayMode, 'from' => $dated->stayFrom, 'to' => $dated->stayTo]);
            } else {
                $part->whereIn('reservations.id', $units->select('reservation_units.reservation_id'));
            }
        });

        if (! $this->usesUnits($filters)) {
            $this->applyStatuses($query, $filters->statuses);
        }

        $this->applyPicks($query, $filters);
        $this->applySearch($query, $scope, $filters->search);
        $this->applyRemarks($query, $filters->remarks);
    }

    /**
     * Run `$apply` once per day shift of the scope, with the filters' dates moved by the shift and the properties that
     * have it. One shift (always so for one property) runs on the query itself; more each run in their own `or` group,
     * limited to their properties.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  Closure(Builder<TModel>, non-empty-list<Property>, ReservationListFiltersData): void  $apply
     */
    private function eachShift(Builder $query, ReservationListScope $scope, ReservationListFiltersData $filters, Closure $apply): void
    {
        $parts = $scope->byShift();

        if (count($parts) === 1) {
            $apply($query, reset($parts), $filters->shifted((int) array_key_first($parts)));

            return;
        }

        $query->where(function (Builder $query) use ($parts, $filters, $apply): void {
            foreach ($parts as $shift => $properties) {
                $query->orWhere(function (Builder $part) use ($shift, $properties, $filters, $apply): void {
                    $part->whereIn('reservations.property_id', array_map(fn (Property $property): int => $property->id, $properties));
                    $apply($part, $properties, $filters->shifted($shift));
                });
            }
        });
    }

    /**
     * Whether the filters' rule keeps reservations by their units (Arrivals, Departures, In house), not by the stay range
     * and the Status filter.
     */
    private function usesUnits(ReservationListFiltersData $filters): bool
    {
        return $filters->rule->movement() !== null || $filters->rule === ReservationViewRule::InHouse;
    }

    /**
     * One count per status for the reservations that match every filter except the status, for the Status filter.
     *
     * @return array<string, int> By status value
     */
    public function statusCounts(Property|ReservationListScope $scope, ReservationListFiltersData $filters): array
    {
        $scope = ReservationListScope::of($scope);
        $query = $this->base($scope);

        $this->applyPicks($query, $filters);
        $this->applySearch($query, $scope, $filters->search);
        $this->applyRemarks($query, $filters->remarks);
        $this->eachShift($query, $scope, $filters, fn (Builder $part, array $properties, ReservationListFiltersData $dated) => $this->applyStay($part, ['mode' => $dated->stayMode, 'from' => $dated->stayFrom, 'to' => $dated->stayTo]));

        return $query->toBase()
            ->select('reservations.status', DB::raw('count(*) as total'))
            ->groupBy('reservations.status')
            ->pluck('total', 'status')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    /**
     * The ticked statuses of the Status filter, from `filter[statuses]` (a comma list), or the view's when the URL has
     * none. `any` ticks nothing. Unknown values are ignored. An old status tab link (`filter[status]=confirmed`,
     * `completed` or `cancelled`) ticks that status. Empty means every status.
     *
     * @return list<ReservationStatus>
     */
    private function statuses(Request $request, ReservationView $view): array
    {
        $value = $request->input('filter.statuses');
        $legacy = $request->input('filter.status');

        if ($value === self::ANY) {
            return [];
        }

        if ($value === null && (! is_string($legacy) || ReservationStatus::tryFrom($legacy) === null || BuiltinReservationView::fromLegacyTab($legacy) !== null)) {
            return $this->viewStatuses($view);
        }

        $values = is_array($value) ? $value : (is_string($value) ? explode(',', $value) : []);

        if (is_string($legacy)) {
            $values[] = $legacy;
        }

        $statuses = [];

        foreach (ReservationStatus::cases() as $status) {
            if (in_array($status->value, $values, true)) {
                $statuses[] = $status;
            }
        }

        return $statuses;
    }

    /**
     * @return list<ReservationStatus>
     */
    private function viewStatuses(ReservationView $view): array
    {
        $saved = $view->statuses->map(fn (ReservationViewStatus $status): ReservationStatus => $status->status)->all();

        return array_values(array_filter(ReservationStatus::cases(), fn (ReservationStatus $status): bool => in_array($status, $saved, true)));
    }

    /**
     * The ticked ids of `filter[{name}]` (a comma list), or those the view saved. `any` ticks nothing. A value that is not
     * a number is ignored, and a list of only such values gives the view's.
     *
     * @param  EloquentCollection<int, covariant Model>  $saved
     * @return list<int>
     */
    private function pickedIds(Request $request, string $name, EloquentCollection $saved): array
    {
        $value = $request->input("filter.{$name}");

        if ($value === self::ANY) {
            return [];
        }

        $values = is_array($value) ? $value : (is_string($value) ? explode(',', $value) : []);
        $ids = array_filter($values, fn (mixed $id): bool => is_string($id) && ctype_digit($id) && strlen($id) < 19);

        return array_values(array_unique(array_map(intval(...), $ids !== [] ? $ids : $saved->modelKeys())));
    }

    /**
     * The ticked kinds of the Remarks filter, from `filter[remark]` (a comma list), or the view's. `any` ticks nothing.
     * Unknown values are ignored, and a list of only unknown values gives the view's.
     *
     * @return list<RemarkKind>
     */
    private function remarks(Request $request, ReservationView $view): array
    {
        $value = $request->input('filter.remark');

        if ($value === self::ANY) {
            return [];
        }

        $ticked = fn (array $values): array => array_values(array_filter(RemarkKind::cases(), fn (RemarkKind $kind): bool => in_array($kind->value, $values, true)));
        $kinds = $ticked(is_array($value) ? $value : (is_string($value) ? explode(',', $value) : []));

        return $kinds !== [] ? $kinds : $ticked($view->remarkKinds->map(fn (ReservationViewRemarkKind $kind): string => $kind->kind->value)->all());
    }

    /**
     * True for Everyone: `filter[movement]=all`, or the view's when the URL has no mode. `todo` is To do.
     */
    private function everyone(Request $request, ReservationView $view): bool
    {
        return match ($request->input('filter.movement')) {
            self::MOVEMENT_EVERYONE => true,
            self::MOVEMENT_TO_DO => false,
            default => $view->shows_everyone,
        };
    }

    /**
     * The reservations whose booker has another Completed reservation with a lower id (a repeat guest). One query.
     *
     * @param  Collection<int, Reservation>  $reservations
     * @return list<int> Reservation ids
     */
    public function repeatReservationIds(Property|ReservationListScope $scope, Collection $reservations): array
    {
        if ($reservations->isEmpty()) {
            return [];
        }

        $firstCompleted = DB::table('reservations')
            ->whereIn('property_id', ReservationListScope::of($scope)->ids())
            ->where('status', ReservationStatus::Completed->value)
            ->whereIn('booker_guest_id', $reservations->pluck('booker_guest_id')->unique()->all())
            ->groupBy('booker_guest_id')
            ->selectRaw('booker_guest_id, min(id) as first_id')
            ->pluck('first_id', 'booker_guest_id');

        return array_values(array_map(intval(...), $reservations
            ->filter(fn (Reservation $reservation): bool => $firstCompleted->has($reservation->booker_guest_id) && (int) $firstCompleted[$reservation->booker_guest_id] < $reservation->id)
            ->pluck('id')
            ->all()));
    }

    /**
     * Reservations of the property joined once to their unit, total and ledger aggregates. A reservation with no folio
     * that is not Voided has no ledger row; the list reads its paid amount and balance as 0.
     *
     * @return Builder<Reservation>
     */
    private function base(ReservationListScope $scope): Builder
    {
        $holding = "'".implode("', '", array_map(fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory()))."'";
        $ids = $scope->ids();

        $units = DB::table('reservation_units')
            ->whereIn('property_id', $ids)
            ->groupBy('reservation_id')
            ->selectRaw("reservation_id,
                coalesce(min(arrival_date) filter (where status in ({$holding})), min(arrival_date)) as first_arrival,
                coalesce(max(departure_date) filter (where status in ({$holding})), max(departure_date)) as last_departure,
                count(*) filter (where status in ({$holding})) as live_units,
                count(*) as all_units,
                coalesce(sum(adults) filter (where status in ({$holding})), 0) as adults,
                coalesce(sum(children) filter (where status in ({$holding})), 0) as children");

        return $this->money->join(
            Reservation::query()
                ->whereIn('reservations.property_id', $ids)
                ->leftJoinSub($units, 'stay', 'stay.reservation_id', '=', 'reservations.id'),
            $ids,
        );
    }

    /**
     * Sort by the filters' sort, after the group. `filters()` has already turned an unknown sort into the view's, so the
     * list and its export sort alike and an old or edited `sort` never fails the page.
     *
     * @param  Builder<Reservation>  $query
     */
    private function orderBySort(Builder $query, ReservationListFiltersData $filters): void
    {
        $column = self::SORTS[ltrim($filters->sort, '-')] ?? self::SORTS['arrival'];

        $query->orderByRaw($column.(str_starts_with($filters->sort, '-') ? ' desc' : ' asc'));
    }

    /**
     * The units a view other than All is about, by the unit rules of the Guest list reports. Arrivals and Departures:
     * units moving on the one date; To do keeps only those still in the movement's pending status. In house: units staying
     * in the stay range, so a unit departing on its first date is in Departures. Null for All.
     *
     * @param  non-empty-list<Property>  $properties  Properties of one day shift: `$filters` carries their dates.
     * @return Builder<ReservationUnit>|null
     */
    private function ruleUnits(array $properties, ReservationListFiltersData $filters): ?Builder
    {
        $movement = $filters->rule->movement();
        $ids = array_map(fn (Property $property): int => $property->id, $properties);

        if ($movement === null) {
            return $filters->rule === ReservationViewRule::InHouse ? $this->unitRules->staying($ids, $filters->stayFrom, $filters->stayTo) : null;
        }

        $day = $filters->stayFrom ?? $this->defaultStayFrom($properties[0])->toDateString();
        $units = $movement === UnitMovement::Arrivals
            ? $this->unitRules->arriving($ids, $day, $day)
            : $this->unitRules->departing($ids, $day, $day);

        return $filters->everyone ? $units : $units->where('reservation_units.status', $movement->pendingStatus()->value);
    }

    /**
     * One row per room for a grouping by a room field: only the units the view is about. On All, those of the stay range.
     * Each day shift of the scope has its own units and date.
     *
     * @param  Builder<Reservation>  $query
     */
    private function joinRooms(Builder $query, ReservationListScope $scope, ReservationListFiltersData $filters): void
    {
        if (! $filters->groupBy->listsRooms()) {
            return;
        }

        $units = [];
        $dates = [];

        foreach ($scope->byShift() as $shift => $properties) {
            $dated = $filters->shifted($shift);
            $units[] = $this->ruleUnits($properties, $dated)
                ?? $this->unitRules->all(array_map(fn (Property $property): int => $property->id, $properties), $dated->stayFrom, $dated->stayTo);

            foreach ($properties as $property) {
                $dates[$property->id] = $dated->stayFrom ?? $this->defaultStayFrom($property)->toDateString();
            }
        }

        $this->roomRows->join(
            $query,
            count($units) === 1 ? $units[0] : ReservationUnit::query()->where(function (Builder $any) use ($units): void {
                foreach ($units as $part) {
                    $any->orWhereIn('reservation_units.id', $part->select('reservation_units.id'));
                }
            }),
            $filters->groupBy,
            $dates,
        );
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<ReservationStatus>  $statuses  Empty keeps every status
     */
    private function applyStatuses(Builder $query, array $statuses): void
    {
        if ($statuses !== []) {
            $query->whereIn('reservations.status', array_map(fn (ReservationStatus $status): string => $status->value, $statuses));
        }
    }

    /**
     * Keep the reservations with any of the ticked sources, companies, sales people and market segments. A filter with
     * nothing ticked keeps every reservation, and the filters combine.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    private function applyPicks(Builder $query, ReservationListFiltersData $filters): void
    {
        $picks = [
            'booking_source_id' => $filters->sources,
            'company_id' => $filters->companies,
            'sales_person_id' => $filters->salesPeople,
            'market_segment_id' => $filters->marketSegments,
        ];

        foreach ($picks as $column => $ids) {
            if ($ids !== []) {
                $query->whereIn("reservations.{$column}", $ids);
            }
        }
    }

    /**
     * Matches the reference, the short code, the external reference, and the name, email or phone of the booker or any unit guest.
     * A local phone number also matches the stored E.164 number.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    private function applySearch(Builder $query, ReservationListScope $scope, mixed $value): void
    {
        $search = is_string($value) ? trim($value) : '';

        if ($search === '') {
            return;
        }

        $guestProperties = $scope->guestProperties();
        $phones = array_values(array_unique(array_filter(array_map(
            fn (Property $property): ?string => $this->guestMatcher->normalizePhone($search, $property),
            $guestProperties,
        ))));
        $guests = fn (): Builder => Guest::query()
            ->select('guests.id')
            ->whereIn('guests.property_id', array_map(fn (Property $property): int => $property->id, $guestProperties))
            ->where(function (Builder $guests) use ($search, $phones): void {
                $guests->matchingText($search);

                if ($phones !== []) {
                    $guests->orWhereIn('guests.phone', $phones);
                }
            });

        $query->where(function (Builder $query) use ($search, $guests): void {
            $query->whereLike('reservations.reference', "%{$search}%")
                ->orWhereLike('reservations.short_code', "%{$search}%")
                ->orWhereLike('reservations.external_reference', "%{$search}%")
                ->orWhereIn('reservations.booker_guest_id', $guests())
                ->orWhereIn('reservations.id', ReservationUnit::query()
                    ->select('reservation_units.reservation_id')
                    ->whereIn('reservation_units.id', UnitGuest::query()->select('unit_guests.reservation_unit_id')->whereIn('unit_guests.guest_id', $guests())));
        });
    }

    /**
     * Keep the reservations with a remark of any of the kinds that has text, of the booking or of one of its units. No kinds keeps every reservation.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<RemarkKind>  $kinds
     */
    private function applyRemarks(Builder $query, array $kinds): void
    {
        if ($kinds === []) {
            return;
        }

        $values = array_column($kinds, 'value');

        $query->where(fn (Builder $query) => $query
            ->whereExists(fn ($remarks) => $remarks->selectRaw('1')
                ->from('reservation_remarks')
                ->whereColumn('reservation_remarks.reservation_id', 'reservations.id')
                ->whereIn('reservation_remarks.kind', $values)
                ->where('reservation_remarks.body', '!=', ''))
            ->orWhereExists(fn ($remarks) => $remarks->selectRaw('1')
                ->from('reservation_unit_remarks')
                ->join('reservation_units as remark_units', 'remark_units.id', '=', 'reservation_unit_remarks.reservation_unit_id')
                ->whereColumn('remark_units.reservation_id', 'reservations.id')
                ->whereIn('reservation_unit_remarks.kind', $values)
                ->where('reservation_unit_remarks.body', '!=', '')));
    }

    /**
     * A stay overlaps the range when it arrives on or before the last date and departs after the first date.
     *
     * @param  Builder<Reservation>  $query
     * @param  array{mode: string, from: ?string, to: ?string}  $stay
     */
    private function applyStay(Builder $query, array $stay): void
    {
        if ($stay['from'] !== null) {
            $query->where('stay.last_departure', '>', $stay['from']);
        }

        if ($stay['to'] !== null) {
            $query->where('stay.first_arrival', '<=', $stay['to']);
        }
    }
}
