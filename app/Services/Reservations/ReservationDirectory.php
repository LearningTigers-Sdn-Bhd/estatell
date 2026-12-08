<?php

namespace App\Services\Reservations;

use App\Enums\FolioStatus;
use App\Enums\RemarkKind;
use App\Enums\ReservationStatus;
use App\Enums\SystemTransactionCode;
use App\Enums\TransactionKind;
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
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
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
 * Each row carries the dates, unit counts, occupancy and total of the units that hold inventory (dates fall back to
 * all units when none does), and the paid amount (real payments, not the DIRECT_BILL line), the amount billed to the company and the balance of the folios that are not Voided, from three grouped
 * sub-queries joined once. See docs/12-reservations/06-reservation-page.md.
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
     * The money figures of one reservation, from the same query as the list: the room total, what was paid, what is
     * billed to a company and the balance, as decimal strings.
     *
     * @return array{total: string, paid: string, billed: string, balance: string}
     */
    public function money(Property $property, Reservation $reservation): array
    {
        $row = $this->base($property)
            ->where('reservations.id', $reservation->id)
            ->toBase()
            ->select($this->moneyColumns())
            ->first();

        return [
            'total' => BigDecimal::of((string) ($row->stay_total ?? '0'))->toScale(2)->__toString(),
            'paid' => (string) ($row->paid ?? '0.00'),
            'billed' => (string) ($row->billed ?? '0.00'),
            'balance' => (string) ($row->balance ?? '0.00'),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, Reservation>
     */
    public function paginate(Property $property, Request $request): LengthAwarePaginator
    {
        $base = $this->base($property)->select([
            'reservations.*',
            'stay.first_arrival',
            'stay.last_departure',
            'stay.live_units',
            'stay.all_units',
            'stay.adults',
            'stay.children',
            ...$this->moneyColumns(),
        ]);
        $movement = $this->movement($request);

        if ($this->tab($request) === self::TAB_DIETARY) {
            $this->applyDietary($base, $this->stay($property, $request));
        } elseif ($this->tab($request) === self::TAB_IN_HOUSE) {
            $this->applyInHouse($base, $property, $this->stay($property, $request));
        } elseif ($movement === null) {
            $this->applyStay($base, $this->stay($property, $request));
            $this->applyStatuses($base, $this->statuses($request));
        } else {
            $this->applyMovement($base, $property, $movement, $this->defaultStayFrom($property));
        }

        return QueryBuilder::for($base, $request)
            ->allowedFilters(
                AllowedFilter::callback('status', fn () => null),
                AllowedFilter::callback('statuses', fn () => null),
                AllowedFilter::callback('source', fn (Builder $query, mixed $value) => $this->applySource($query, $value)),
                AllowedFilter::callback('search', fn (Builder $query, mixed $value) => $this->applySearch($query, $property, $value)),
                AllowedFilter::callback('stay', fn () => null),
            )
            ->allowedSorts(...array_map(
                fn (string $name): AllowedSort => $this->sort($name),
                array_keys(self::SORTS),
            ))
            ->defaultSort($this->sort('arrival'))
            ->orderBy('reservations.id')
            ->with(['booker', 'bookingSource', 'remarks' => fn ($remarks) => $remarks->where('kind', RemarkKind::Dietary->value)])
            ->with(['units' => fn ($units) => $units->orderBy('id'), 'units.roomType', 'units.dayUse'])
            ->when(Transportation::allows($property, TransportMode::Boat), fn (Builder $query) => $query->with('units.boatTrips'))
            ->paginate(self::PER_PAGE)
            ->withQueryString();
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
        $this->applyStay($query, $this->stay($property, $request));

        return $query->toBase()
            ->select('reservations.status', DB::raw('count(*) as total'))
            ->groupBy('reservations.status')
            ->pluck('total', 'status')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    /**
     * One count per movement tab for the business date. They follow the search and source filters, not the stay
     * filter, because a movement tab always shows the business date.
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
            $this->applyMovement($query, $property, $movement, $date);

            $counts[$movement->value] = $query->count();
        }

        return $counts;
    }

    /**
     * The In house tab count. Like the tab, it follows the search, source and stay filters, not the Status filter.
     */
    public function inHouseCount(Property $property, Request $request): int
    {
        $query = $this->base($property);

        $this->applySource($query, $request->input('filter.source'));
        $this->applySearch($query, $property, $request->input('filter.search'));
        $this->applyInHouse($query, $property, $this->stay($property, $request));

        return $query->count();
    }

    /**
     * The Diet tab count. Like the tab, it follows the search, source and stay filters and leaves out Cancelled.
     */
    public function dietaryCount(Property $property, Request $request): int
    {
        $query = $this->base($property);

        $this->applySource($query, $request->input('filter.source'));
        $this->applySearch($query, $property, $request->input('filter.search'));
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

        $holding = array_map(fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory());
        $nightAmounts = DB::table('unit_nights')
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->where('reservation_units.property_id', $property->id)
            ->whereIn('reservation_units.status', $holding)
            ->select('reservation_units.reservation_id', 'unit_nights.amount');
        $dayUseAmounts = DB::table('unit_day_uses')
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_day_uses.reservation_unit_id')
            ->where('reservation_units.property_id', $property->id)
            ->whereIn('reservation_units.status', $holding)
            ->select('reservation_units.reservation_id', 'unit_day_uses.amount');
        $totals = DB::query()
            ->fromSub($nightAmounts->unionAll($dayUseAmounts), 'amounts')
            ->groupBy('amounts.reservation_id')
            ->selectRaw('amounts.reservation_id, sum(amounts.amount) as total');

        $ledger = DB::table('folios')
            ->leftJoin('folio_lines', 'folio_lines.folio_id', '=', 'folios.id')
            ->leftJoin('transaction_codes', 'transaction_codes.id', '=', 'folio_lines.transaction_code_id')
            ->where('folios.property_id', $property->id)
            ->where('folios.status', '!=', FolioStatus::Voided->value)
            ->groupBy('folios.reservation_id')
            ->selectRaw('folios.reservation_id,
                (-coalesce(sum(folio_lines.amount) filter (where folio_lines.kind = ? and transaction_codes.system_key is distinct from ?), 0))::numeric(14, 2) as paid,
                (-coalesce(sum(folio_lines.amount) filter (where folio_lines.kind = ? and transaction_codes.system_key = ?), 0))::numeric(14, 2) as billed,
                coalesce(sum(folio_lines.amount), 0)::numeric(14, 2) as balance', [
                TransactionKind::Payment->value, SystemTransactionCode::DirectBillPayment->value,
                TransactionKind::Payment->value, SystemTransactionCode::DirectBillPayment->value,
            ]);

        return Reservation::query()
            ->where('reservations.property_id', $property->id)
            ->leftJoinSub($units, 'stay', 'stay.reservation_id', '=', 'reservations.id')
            ->leftJoinSub($totals, 'totals', 'totals.reservation_id', '=', 'reservations.id')
            ->leftJoinSub($ledger, 'ledger', 'ledger.reservation_id', '=', 'reservations.id');
    }

    /**
     * The room total, paid, billed and balance columns that read the `totals` and `ledger` joins of base().
     *
     * @return list<Expression>
     */
    private function moneyColumns(): array
    {
        return [
            DB::raw('coalesce(totals.total, 0) as stay_total'),
            DB::raw('coalesce(ledger.paid, 0)::numeric(14, 2) as paid'),
            DB::raw('coalesce(ledger.billed, 0)::numeric(14, 2) as billed'),
            DB::raw('coalesce(ledger.balance, 0)::numeric(14, 2) as balance'),
        ];
    }

    private function sort(string $name): AllowedSort
    {
        $column = self::SORTS[$name];

        return AllowedSort::callback($name, fn (Builder $query, bool $descending) => $query->orderByRaw($column.($descending ? ' desc' : ' asc')));
    }

    /**
     * Keep the reservations with a unit that still has to make the move on the date: the Arriving or Departing unit
     * rule on that date, with the unit still in the movement's pending status. A group counts once.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    private function applyMovement(Builder $query, Property $property, UnitMovement $movement, CarbonImmutable $date): void
    {
        $day = $date->toDateString();
        $units = $movement === UnitMovement::Arrivals
            ? $this->unitRules->arriving($property, $day, $day)
            : $this->unitRules->departing($property, $day, $day);

        $query->whereIn('reservations.id', $units
            ->where('reservation_units.status', $movement->pendingStatus()->value)
            ->select('reservation_units.reservation_id'));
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
        $query->where('reservations.status', '!=', ReservationStatus::Cancelled->value)
            ->whereExists(fn ($remarks) => $remarks->selectRaw('1')
                ->from('reservation_remarks')
                ->whereColumn('reservation_remarks.reservation_id', 'reservations.id')
                ->where('reservation_remarks.kind', RemarkKind::Dietary->value)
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
