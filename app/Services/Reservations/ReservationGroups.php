<?php

namespace App\Services\Reservations;

use App\Data\Reservations\ReservationGroupData;
use App\Data\Reservations\ReservationListFiltersData;
use App\Enums\ReservationGrouping;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The groups of the reservations list: the key and order of each `ReservationGrouping` in SQL, and the headings of a
 * page. The list is paginated, so the query sorts by the group before the list's own sort. Expects the list query of
 * `ReservationDirectory`. See docs/12-reservations/18-list-views.md#phase-4-group-by.
 */
class ReservationGroups
{
    private const string NO_VALUE = 'none';

    private const string OWING = 'owing';

    private const string NOTHING_OWING = 'nothing_owing';

    /**
     * Sort by the group first. A group with no value comes last.
     *
     * @param  Builder<Reservation>  $query
     */
    public function order(Builder $query, ReservationListFiltersData $filters): void
    {
        if ($filters->groupBy === ReservationGrouping::None) {
            return;
        }

        $query
            ->orderByRaw($this->position($filters->groupBy).$this->direction($filters).' nulls last')
            ->orderByRaw($this->key($filters->groupBy));
    }

    /**
     * How many reservations each group has, in the order of the list. One query.
     *
     * @param  Builder<Reservation>  $query  The filtered list query, without columns or sort.
     * @return list<array{key: string, count: int}>
     */
    public function counts(Builder $query, ReservationListFiltersData $filters): array
    {
        $rows = $query->toBase()->select([
            DB::raw($this->key($filters->groupBy).' as group_key'),
            DB::raw($this->position($filters->groupBy).' as group_position'),
        ]);

        return array_values(DB::query()
            ->fromSub($rows, 'grouped')
            ->groupBy('group_key', 'group_position')
            ->selectRaw('group_key, count(*) as total')
            ->orderByRaw('group_position'.$this->direction($filters).' nulls last')
            ->orderBy('group_key')
            ->get()
            ->map(fn (object $row): array => ['key' => (string) $row->group_key, 'count' => (int) $row->total])
            ->all());
    }

    /**
     * The headings of one page, each with its reservations in the order of the page.
     *
     * @param  list<array{key: string, count: int}>  $counts  From `counts()`.
     * @param  Collection<int, Reservation>  $reservations  The page.
     * @param  int  $offset  How many reservations the earlier pages hold.
     * @return list<ReservationGroupData>
     */
    public function headings(ReservationGrouping $grouping, array $counts, Collection $reservations, int $offset): array
    {
        $byKey = $reservations->groupBy(fn (Reservation $reservation): string => $this->keyOf($grouping, $reservation));
        $headings = [];
        $start = 0;

        foreach ($counts as ['key' => $key, 'count' => $count]) {
            $rows = $byKey->get($key);

            if ($rows !== null) {
                $headings[] = new ReservationGroupData(
                    key: $key,
                    label: $this->label($grouping, $rows->firstOrFail()),
                    count: $count,
                    isContinued: $start < $offset,
                    reservationIds: array_values($rows->map(fn (Reservation $reservation): int => $reservation->id)->all()),
                );
            }

            $start += $count;
        }

        return $headings;
    }

    /**
     * The group of a reservation as text, in SQL. `keyOf()` gives the same text from a loaded reservation.
     *
     * @return literal-string
     */
    private function key(ReservationGrouping $grouping): string
    {
        $value = match ($grouping) {
            ReservationGrouping::None => 'null',
            ReservationGrouping::Status => 'reservations.status',
            ReservationGrouping::Source => 'reservations.booking_source_id',
            ReservationGrouping::Company => 'reservations.company_id',
            ReservationGrouping::MarketSegment => 'reservations.market_segment_id',
            ReservationGrouping::SalesPerson => 'reservations.sales_person_id',
            ReservationGrouping::ArrivalDate => 'stay.first_arrival',
            ReservationGrouping::Balance => "case when coalesce(ledger.balance, 0) > 0 then '".self::OWING."' else '".self::NOTHING_OWING."' end",
        };

        return "coalesce(({$value})::text, '".self::NO_VALUE."')";
    }

    private function keyOf(ReservationGrouping $grouping, Reservation $reservation): string
    {
        return (string) (match ($grouping) {
            ReservationGrouping::None => null,
            ReservationGrouping::Status => $reservation->status->value,
            ReservationGrouping::Source => $reservation->booking_source_id,
            ReservationGrouping::Company => $reservation->company_id,
            ReservationGrouping::MarketSegment => $reservation->market_segment_id,
            ReservationGrouping::SalesPerson => $reservation->sales_person_id,
            ReservationGrouping::ArrivalDate => $reservation->getAttribute('first_arrival'),
            ReservationGrouping::Balance => $this->owes($reservation) ? self::OWING : self::NOTHING_OWING,
        } ?? self::NO_VALUE);
    }

    /**
     * What the groups sort by, in SQL: statuses in the order of the enum, names A to Z, dates, then owing first.
     *
     * @return literal-string
     */
    private function position(ReservationGrouping $grouping): string
    {
        return match ($grouping) {
            ReservationGrouping::None => 'null::text',
            ReservationGrouping::Status => "array_position(array['".implode("', '", array_column(ReservationStatus::cases(), 'value'))."']::text[], reservations.status::text)",
            ReservationGrouping::Source => '(select lower(booking_sources.name) from booking_sources where booking_sources.id = reservations.booking_source_id)',
            ReservationGrouping::Company => '(select lower(companies.name) from companies where companies.id = reservations.company_id)',
            ReservationGrouping::MarketSegment => '(select lower(market_segments.name) from market_segments where market_segments.id = reservations.market_segment_id)',
            ReservationGrouping::SalesPerson => '(select lower(users.name) from users where users.id = reservations.sales_person_id)',
            ReservationGrouping::ArrivalDate => 'stay.first_arrival',
            ReservationGrouping::Balance => 'case when coalesce(ledger.balance, 0) > 0 then 0 else 1 end',
        };
    }

    /**
     * Arrival dates follow a list sorted by arrival, latest first. Every other group runs one way.
     *
     * @return literal-string
     */
    private function direction(ReservationListFiltersData $filters): string
    {
        return $filters->groupBy === ReservationGrouping::ArrivalDate && $filters->sort === '-arrival' ? ' desc' : ' asc';
    }

    private function label(ReservationGrouping $grouping, Reservation $reservation): string
    {
        $arrival = $reservation->getAttribute('first_arrival');

        return match ($grouping) {
            ReservationGrouping::None => '',
            ReservationGrouping::Status => $reservation->status->label(),
            ReservationGrouping::Source => $reservation->bookingSource->name,
            ReservationGrouping::Company => $reservation->company->name ?? __('No company'),
            ReservationGrouping::MarketSegment => $reservation->marketSegment->name ?? __('No market segment'),
            ReservationGrouping::SalesPerson => $reservation->salesPerson->name ?? __('No sales person'),
            ReservationGrouping::ArrivalDate => $arrival === null ? __('No arrival date') : CarbonImmutable::parse($arrival)->format('d M Y'),
            ReservationGrouping::Balance => $this->owes($reservation) ? __('Owing') : __('Nothing owing'),
        };
    }

    private function owes(Reservation $reservation): bool
    {
        return BigDecimal::of((string) $reservation->getAttribute('balance'))->isPositive();
    }
}
