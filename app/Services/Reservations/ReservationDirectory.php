<?php

namespace App\Services\Reservations;

use App\Data\Reservations\ReservationListFiltersData;
use App\Enums\RemarkKind;
use App\Enums\ReservationStatus;
use App\Enums\TransportMode;
use App\Enums\UnitMovement;
use App\Enums\UnitStatus;
use App\Features\Transportation;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\UnitGuest;
use App\Services\Guests\GuestMatcher;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Property\PropertyToday;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * The reservation list of one property: search, filters, sorts, pagination and status counts from the URL.
 *
 * Each row carries the dates, unit counts and occupancy of the units that hold inventory (dates fall back to all units
 * when none does), from one grouped sub-query, and the money figures of `ReservationMoney`, joined once. See docs/12-reservations/06-reservation-page.md.
 */
class ReservationDirectory
{
    public const int PER_PAGE = 24;

    public const string STAY_ALL = 'all';

    public const string TAB_IN_HOUSE = 'in_house';

    /**
     * The Diet tab: reservations with a dietary remark, for the kitchen. It follows the stay, search and source filters
     * and leaves out Cancelled reservations.
     */
    public const string TAB_DIETARY = 'dietary';

    /**
     * The Everyone mode of the Arrivals and Departures tabs (`filter[movement]=all`): every unit arriving or departing on
     * the business date, done or not. The default, To do, keeps the units still to make the move.
     */
    public const string MOVEMENT_EVERYONE = 'all';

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
    ) {}

    /**
     * The first date of the default stay filter: the business date, or today before the property goes live.
     */
    public function defaultStayFrom(Property $property): CarbonImmutable
    {
        return $this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property);
    }

    /**
     * The stay filter of the request. `mode` is `default` (from the default date, no end), `all` or `custom`.
     * A custom value is `from_to`, and either date may be empty.
     *
     * @return array{mode: 'default'|'all'|'custom', from: ?string, to: ?string}
     */
    public function stay(Property $property, Request $request): array
    {
        $value = $request->input('filter.stay');
        $default = ['mode' => 'default', 'from' => $this->defaultStayFrom($property)->toDateString(), 'to' => null];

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
     * @return LengthAwarePaginator<int, Reservation>
     */
    public function paginate(Property $property, Request $request): LengthAwarePaginator
    {
        return QueryBuilder::for($this->query($property, $this->filters($property, $request)), $request)
            ->allowedFilters(...array_map(
                fn (string $name): AllowedFilter => AllowedFilter::callback($name, fn () => null),
                ['status', 'statuses', 'source', 'search', 'remark', 'stay', 'movement'],
            ))
            ->allowedSorts(...array_map(
                fn (string $name): AllowedSort => $this->sort($name),
                array_keys(self::SORTS),
            ))
            ->defaultSort($this->sort('arrival'))
            ->orderBy('reservations.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Every reservation of the filters, in their sort, for the Reservations report. Same query as the list page.
     *
     * @return EloquentCollection<int, Reservation>
     */
    public function all(Property $property, ReservationListFiltersData $filters): EloquentCollection
    {
        $descending = str_starts_with($filters->sort, '-');
        $name = ltrim($filters->sort, '-');
        $column = self::SORTS[$name] ?? self::SORTS['arrival'];

        return $this->query($property, $filters)
            ->orderByRaw($column.($descending ? ' desc' : ' asc'))
            ->orderBy('reservations.id')
            ->get();
    }

    /**
     * The filters and sort of the request, read once. An unknown sort falls back to arrival.
     */
    public function filters(Property $property, Request $request): ReservationListFiltersData
    {
        $stay = $this->stay($property, $request);
        $source = $request->input('filter.source');
        $search = $request->input('filter.search');
        $sort = $request->input('sort');

        return new ReservationListFiltersData(
            tab: $this->tab($request),
            statuses: $this->statuses($request),
            source: is_string($source) && ctype_digit($source) && strlen($source) < 19 ? (int) $source : null,
            search: is_string($search) && trim($search) !== '' ? trim($search) : null,
            remark: $this->remark($request),
            stayMode: $stay['mode'],
            stayFrom: $stay['from'],
            stayTo: $stay['to'],
            everyone: $this->everyone($request),
            sort: is_string($sort) && isset(self::SORTS[ltrim($sort, '-')]) ? $sort : 'arrival',
        );
    }

    /**
     * The list query of the filters, with its aggregate columns and the relations of every list field, without sort or page.
     *
     * @return Builder<Reservation>
     */
    private function query(Property $property, ReservationListFiltersData $filters): Builder
    {
        $query = $this->base($property)->select([
            'reservations.*',
            'stay.first_arrival',
            'stay.last_departure',
            'stay.live_units',
            'stay.all_units',
            'stay.adults',
            'stay.children',
            ...$this->money->columns(),
        ]);
        $stay = ['mode' => $filters->stayMode, 'from' => $filters->stayFrom, 'to' => $filters->stayTo];
        $movement = UnitMovement::tryFrom($filters->tab);

        if ($filters->tab === self::TAB_DIETARY) {
            $this->applyDietary($query, $stay);
        } elseif ($filters->tab === self::TAB_IN_HOUSE) {
            $this->applyInHouse($query, $property, $stay);
        } elseif ($movement === null) {
            $this->applyStay($query, $stay);
            $this->applyStatuses($query, $filters->statuses);
        } else {
            $this->applyMovement($query, $property, $movement, $this->defaultStayFrom($property), $filters->everyone);
        }

        $this->applySource($query, $filters->source === null ? null : (string) $filters->source);
        $this->applySearch($query, $property, $filters->search);
        $this->applyRemark($query, $filters->remark);

        return $query
            ->with(['booker', 'bookingSource', 'remarks', 'company', 'salesPerson', 'marketSegment'])
            ->with(['units' => fn ($units) => $units->orderBy('id'), 'units.roomType', 'units.dayUse', 'units.ratePlan.inclusions.mealPeriod'])
            ->when(Transportation::allows($property, TransportMode::Boat), fn (Builder $query) => $query->with('units.boatTrips'));
    }

    /**
     * One count per status for the reservations that match every filter except the status.
     *
     * @return array<string, int> By status value
     */
    public function statusCounts(Property $property, Request $request): array
    {
        $query = $this->base($property);

        $this->applySource($query, $request->input('filter.source'));
        $this->applySearch($query, $property, $request->input('filter.search'));
        $this->applyRemark($query, $this->remark($request));
        $this->applyStay($query, $this->stay($property, $request));

        return $query->toBase()
            ->select('reservations.status', DB::raw('count(*) as total'))
            ->groupBy('reservations.status')
            ->pluck('total', 'status')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    /**
     * One count per movement tab for the business date, in the open mode (To do or Everyone). They follow the search,
     * source and remarks filters, not the stay filter, because a movement tab always shows the business date.
     *
     * @return array<string, int> By movement value
     */
    public function movementCounts(Property $property, Request $request): array
    {
        $date = $this->defaultStayFrom($property);
        $counts = [];

        foreach (UnitMovement::cases() as $movement) {
            $query = $this->base($property);

            $this->applySource($query, $request->input('filter.source'));
            $this->applySearch($query, $property, $request->input('filter.search'));
            $this->applyRemark($query, $this->remark($request));
            $this->applyMovement($query, $property, $movement, $date, $this->everyone($request));

            $counts[$movement->value] = $query->count();
        }

        return $counts;
    }

    /**
     * The In house tab count. Like the tab, it follows the search, source, remarks and stay filters, not the Status filter.
     */
    public function inHouseCount(Property $property, Request $request): int
    {
        $query = $this->base($property);

        $this->applySource($query, $request->input('filter.source'));
        $this->applySearch($query, $property, $request->input('filter.search'));
        $this->applyRemark($query, $this->remark($request));
        $this->applyInHouse($query, $property, $this->stay($property, $request));

        return $query->count();
    }

    /**
     * The Diet tab count. Like the tab, it follows the search, source, remarks and stay filters and leaves out Cancelled.
     */
    public function dietaryCount(Property $property, Request $request): int
    {
        $query = $this->base($property);

        $this->applySource($query, $request->input('filter.source'));
        $this->applySearch($query, $property, $request->input('filter.search'));
        $this->applyRemark($query, $this->remark($request));
        $this->applyDietary($query, $this->stay($property, $request));

        return $query->count();
    }

    /**
     * The open tab: empty for All, a movement value (`arrivals`, `departures`), `in_house` or `dietary`. Any other value opens All,
     * so an old link to a status tab (`filter[status]=cancelled`) lands on All with that status ticked.
     */
    public function tab(Request $request): string
    {
        $value = $request->input('filter.status');

        if (! is_string($value)) {
            return '';
        }

        return UnitMovement::tryFrom($value) !== null || in_array($value, [self::TAB_IN_HOUSE, self::TAB_DIETARY], true) ? $value : '';
    }

    /**
     * The ticked statuses of the Status filter, from `filter[statuses]` (a comma list). Unknown values are ignored. An old
     * status tab link (`filter[status]=confirmed`, `completed` or `cancelled`) ticks that status. Empty means every status.
     *
     * @return list<ReservationStatus>
     */
    public function statuses(Request $request): array
    {
        $value = $request->input('filter.statuses');
        $values = is_array($value) ? $value : (is_string($value) ? explode(',', $value) : []);
        $legacy = $request->input('filter.status');

        if ($this->tab($request) === '' && is_string($legacy)) {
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
     * The Remarks filter: the remark kind in `filter[remark]`, or null for any. An unknown value is ignored.
     */
    public function remark(Request $request): ?RemarkKind
    {
        $value = $request->input('filter.remark');

        return is_string($value) ? RemarkKind::tryFrom($value) : null;
    }

    /**
     * True for the Everyone mode of the movement tabs (`filter[movement]=all`). Any other value is To do.
     */
    public function everyone(Request $request): bool
    {
        return $request->input('filter.movement') === self::MOVEMENT_EVERYONE;
    }

    /**
     * The movement tab of the request, or null for All and In house.
     */
    public function movement(Request $request): ?UnitMovement
    {
        $value = $request->input('filter.status');

        return is_string($value) ? UnitMovement::tryFrom($value) : null;
    }

    /**
     * The reservations whose booker has another Completed reservation with a lower id (a repeat guest). One query.
     *
     * @param  Collection<int, Reservation>  $reservations
     * @return list<int> Reservation ids
     */
    public function repeatReservationIds(Property $property, Collection $reservations): array
    {
        if ($reservations->isEmpty()) {
            return [];
        }

        $firstCompleted = DB::table('reservations')
            ->where('property_id', $property->id)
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
    private function base(Property $property): Builder
    {
        $holding = "'".implode("', '", array_map(fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory()))."'";

        $units = DB::table('reservation_units')
            ->where('property_id', $property->id)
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
                ->where('reservations.property_id', $property->id)
                ->leftJoinSub($units, 'stay', 'stay.reservation_id', '=', 'reservations.id'),
            [$property->id],
        );
    }

    private function sort(string $name): AllowedSort
    {
        $column = self::SORTS[$name];

        return AllowedSort::callback($name, fn (Builder $query, bool $descending) => $query->orderByRaw($column.($descending ? ' desc' : ' asc')));
    }

    /**
     * Keep the reservations with a unit arriving or departing on the date, by the Arriving or Departing unit rule. To do
     * keeps only units still in the movement's pending status; Everyone (`$everyone`) keeps them all, like the Arrivals
     * and Departures reports. A group counts once.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    private function applyMovement(Builder $query, Property $property, UnitMovement $movement, CarbonImmutable $date, bool $everyone = false): void
    {
        $day = $date->toDateString();
        $units = $movement === UnitMovement::Arrivals
            ? $this->unitRules->arriving($property, $day, $day)
            : $this->unitRules->departing($property, $day, $day);

        if (! $everyone) {
            $units->where('reservation_units.status', $movement->pendingStatus()->value);
        }

        $query->whereIn('reservations.id', $units->select('reservation_units.reservation_id'));
    }

    /**
     * The In house tab: reservations with a unit that stays in the stay filter range, by the Staying unit rule of the
     * In-house report. The default range starts at the business date, so a unit departing that day is in Departures,
     * not here. A group counts once.
     *
     * @param  Builder<Reservation>  $query
     * @param  array{mode: string, from: ?string, to: ?string}  $stay
     */
    private function applyInHouse(Builder $query, Property $property, array $stay): void
    {
        $query->whereIn('reservations.id', $this->unitRules->staying($property, $stay['from'], $stay['to'])
            ->select('reservation_units.reservation_id'));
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
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    private function applySource(Builder $query, mixed $value): void
    {
        if (is_string($value) && ctype_digit($value) && strlen($value) < 19) {
            $query->where('reservations.booking_source_id', (int) $value);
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
    private function applySearch(Builder $query, Property $property, mixed $value): void
    {
        $search = is_string($value) ? trim($value) : '';

        if ($search === '') {
            return;
        }

        $phone = $this->guestMatcher->normalizePhone($search, $property);
        $guests = fn (): Builder => Guest::query()
            ->select('guests.id')
            ->where('guests.property_id', $property->id)
            ->where(function (Builder $guests) use ($search, $phone): void {
                $guests->matchingText($search);

                if ($phone !== null) {
                    $guests->orWhere('guests.phone', $phone);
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
     * The Diet tab: the stay filter, no Cancelled reservation, and a dietary remark with text.
     *
     * @param  Builder<Reservation>  $query
     * @param  array{mode: string, from: ?string, to: ?string}  $stay
     */
    private function applyDietary(Builder $query, array $stay): void
    {
        $this->applyStay($query, $stay);
        $query->where('reservations.status', '!=', ReservationStatus::Cancelled->value);
        $this->applyRemark($query, RemarkKind::Dietary);
    }

    /**
     * Keep the reservations with a remark of the kind that has text. Null keeps every reservation.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    private function applyRemark(Builder $query, ?RemarkKind $kind): void
    {
        if ($kind === null) {
            return;
        }

        $query->whereExists(fn ($remarks) => $remarks->selectRaw('1')
            ->from('reservation_remarks')
            ->whereColumn('reservation_remarks.reservation_id', 'reservations.id')
            ->where('reservation_remarks.kind', $kind->value)
            ->where('reservation_remarks.body', '!=', ''));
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
