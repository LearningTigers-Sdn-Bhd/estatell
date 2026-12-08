<?php

namespace App\Services\Reservations;

use App\Data\Reservations\ReservationGroupData;
use App\Data\Reservations\ReservationListFiltersData;
use App\Enums\HousekeepingStatus;
use App\Enums\ReservationGrouping;
use App\Enums\ReservationStatus;
use App\Enums\SellUnit;
use App\Enums\UnitStatus;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The groups of the reservations list: the key, order and name of each `ReservationGrouping` in SQL, and the headings of
 * a page. The list is paginated, so the query sorts by the group before the list's own sort. Expects the list query of
 * `ReservationDirectory`; a grouping by a room field also needs the joins of `ReservationRoomRows`. With several
 * properties (`$perProperty`), a grouping whose values belong to a property gives each property its own groups, by
 * property name, and its heading names the property. See docs/12-reservations/18-list-views.md#phase-4-group-by and
 * #phase-5-group-mode.
 */
class ReservationGroups
{
    private const string NO_VALUE = 'none';

    /** A unit with no room yet. It sorts after `NO_VALUE`. */
    private const string NO_ROOM = 'unassigned';

    private const string OWING = 'owing';

    private const string NOTHING_OWING = 'nothing_owing';

    /** The name of a row's property, in SQL. */
    private const string PROPERTY_NAME = '(select properties.name from properties where properties.id = reservations.property_id)';

    /**
     * Select the group of each row (`group_key`) and sort by it first. A group with no value comes last. Room rows also
     * get `is_first_row`: true on the topmost row of each reservation, which shows its money. `$perProperty`: the list
     * has several properties.
     *
     * @param  Builder<Reservation>  $query
     */
    public function order(Builder $query, ReservationListFiltersData $filters, bool $perProperty = false): void
    {
        if ($filters->groupBy === ReservationGrouping::None) {
            return;
        }

        $prefixed = $this->prefixed($filters->groupBy, $perProperty);
        $key = $prefixed ? $this->propertyKey($filters->groupBy) : $this->key($filters->groupBy);
        $position = $this->position($filters->groupBy);

        if ($prefixed) {
            $query->orderByRaw('lower('.self::PROPERTY_NAME.')')->orderBy('reservations.property_id');
        }

        if ($filters->groupBy->listsRooms()) {
            $query->addSelect(DB::raw("row_number() over (partition by reservations.id order by {$position} asc nulls last, {$key}, room_unit.id) = 1 as is_first_row"));
        }

        $query
            ->addSelect(DB::raw($key.' as group_key'))
            ->orderByRaw($position.$this->direction($filters).' nulls last')
            ->orderByRaw($key);
    }

    /**
     * The groups in the order of the list (two properties with the same name keep the order of `order()`: by id), with their rows, and for room rows the rooms, beds, adults and children of the
     * units that hold inventory. One query.
     *
     * @param  Builder<Reservation>  $query  The filtered list query, without columns or sort.
     * @return list<array{key: string, value: string, property: ?string, name: ?string, rows: int, rooms: int, beds: int, adults: int, children: int}>
     */
    public function totals(Builder $query, ReservationListFiltersData $filters, bool $perProperty = false): array
    {
        $listsRooms = $filters->groupBy->listsRooms();
        $prefixed = $this->prefixed($filters->groupBy, $perProperty);
        $holding = "'".implode("', '", array_map(fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory()))."'";
        $bed = "'".SellUnit::Bed->value."'";
        $rows = $query->toBase()->select([
            DB::raw(($prefixed ? $this->propertyKey($filters->groupBy) : $this->key($filters->groupBy)).' as group_key'),
            DB::raw($this->key($filters->groupBy).' as group_value'),
            DB::raw(($prefixed ? self::PROPERTY_NAME : 'null::text').' as group_property'),
            DB::raw(($prefixed ? 'reservations.property_id' : 'null::bigint').' as group_property_id'),
            DB::raw($this->position($filters->groupBy).' as group_position'),
            DB::raw($this->name($filters->groupBy).' as group_name'),
            DB::raw($listsRooms ? "room_unit.status in ({$holding}) as is_held" : 'false as is_held'),
            DB::raw($listsRooms ? "row_type.sell_unit = {$bed} as is_bed" : 'false as is_bed'),
            DB::raw($listsRooms ? 'room_unit.adults' : '0 as adults'),
            DB::raw($listsRooms ? 'room_unit.children' : '0 as children'),
        ]);

        return array_values(DB::query()
            ->fromSub($rows, 'grouped')
            ->groupBy('group_key', 'group_value', 'group_property', 'group_property_id', 'group_position', 'group_name')
            ->selectRaw('group_key, group_value, group_property, group_name, count(*) as total,
                count(*) filter (where is_held and not is_bed) as rooms,
                count(*) filter (where is_held and is_bed) as beds,
                coalesce(sum(adults) filter (where is_held), 0) as adults,
                coalesce(sum(children) filter (where is_held), 0) as children')
            ->orderByRaw('lower(group_property) nulls first')
            ->orderBy('group_property_id')
            ->orderByRaw('group_position'.$this->direction($filters).' nulls last')
            ->orderBy('group_key')
            ->get()
            ->map(fn (object $row): array => [
                'key' => (string) $row->group_key,
                'value' => (string) $row->group_value,
                'property' => $row->group_property,
                'name' => $row->group_name,
                'rows' => (int) $row->total,
                'rooms' => (int) $row->rooms,
                'beds' => (int) $row->beds,
                'adults' => (int) $row->adults,
                'children' => (int) $row->children,
            ])
            ->all());
    }

    /**
     * The headings of one page, each with its rows in the order of the page.
     *
     * @param  list<array{key: string, value: string, property: ?string, name: ?string, rows: int, rooms: int, beds: int, adults: int, children: int}>  $totals  From `totals()`.
     * @param  Collection<int, Reservation>  $page  The rows, from a query that went through `order()`.
     * @param  int  $offset  How many rows the earlier pages hold.
     * @return list<ReservationGroupData>
     */
    public function headings(ReservationGrouping $grouping, array $totals, Collection $page, int $offset): array
    {
        $byKey = $page->groupBy(fn (Reservation $row): string => (string) $row->getAttribute('group_key'));
        $headings = [];
        $start = 0;

        foreach ($totals as $total) {
            $rows = $byKey->get($total['key']);

            if ($rows !== null) {
                $headings[] = ReservationGroupData::fromTotals(
                    $total,
                    $total['property'] === null
                        ? $this->label($grouping, $total['value'], $total['name'])
                        : $total['property'].' · '.$this->label($grouping, $total['value'], $total['name']),
                    $grouping->listsRooms(),
                    $start < $offset,
                    array_values($rows->map(fn (Reservation $row): string => $this->rowKey($row))->all()),
                );
            }

            $start += $total['rows'];
        }

        return $headings;
    }

    /**
     * The key of a row of the list: the reservation id, or for a room row its unit and group, because a unit has a row
     * under each of its meals.
     */
    public function rowKey(Reservation $row): string
    {
        $unitId = $row->getAttribute('row_unit_id');

        return $unitId === null ? (string) $row->id : "{$row->id}-{$unitId}-{$row->getAttribute('group_key')}";
    }

    /**
     * The group of a row as text, in SQL.
     *
     * @return literal-string
     */
    private function key(ReservationGrouping $grouping): string
    {
        $value = match ($grouping) {
            ReservationGrouping::None => 'null',
            ReservationGrouping::Property => 'reservations.property_id',
            ReservationGrouping::Status => 'reservations.status',
            ReservationGrouping::Source => 'reservations.booking_source_id',
            ReservationGrouping::Company => 'reservations.company_id',
            ReservationGrouping::MarketSegment => 'reservations.market_segment_id',
            ReservationGrouping::SalesPerson => 'reservations.sales_person_id',
            ReservationGrouping::ArrivalDate => 'stay.first_arrival',
            ReservationGrouping::Balance => "case when coalesce(ledger.balance, 0) > 0 then '".self::OWING."' else '".self::NOTHING_OWING."' end",
            ReservationGrouping::RoomType => 'row_type.id',
            ReservationGrouping::RoomGroup => "case when row_room.id is null then '".self::NO_ROOM."' else row_group.id::text end",
            ReservationGrouping::HousekeepingStatus => "case when row_room.id is null then '".self::NO_ROOM."' else coalesce(row_bed_status.status, row_room_status.status) end",
            ReservationGrouping::MealTime => 'row_meal.id',
        };

        return "coalesce(({$value})::text, '".self::NO_VALUE."')";
    }

    /**
     * Whether each property has its own groups: a grouping whose values belong to a property, on a list of several.
     */
    private function prefixed(ReservationGrouping $grouping, bool $perProperty): bool
    {
        return $perProperty && $grouping->belongsToProperty();
    }

    /**
     * The group of a row with its property, in SQL, so two properties' "Deluxe" never merge.
     *
     * @return literal-string
     */
    private function propertyKey(ReservationGrouping $grouping): string
    {
        return "(reservations.property_id::text || ':' || ".$this->key($grouping).')';
    }

    /**
     * What the groups sort by, in SQL: statuses in the order of the enum, names A to Z, dates, owing first, room types and
     * room groups in the property's order, and meals by start time.
     *
     * @return literal-string
     */
    private function position(ReservationGrouping $grouping): string
    {
        return match ($grouping) {
            ReservationGrouping::None => 'null::text',
            ReservationGrouping::Status => "array_position(array['".implode("', '", array_column(ReservationStatus::cases(), 'value'))."']::text[], reservations.status::text)",
            ReservationGrouping::Property, ReservationGrouping::Source, ReservationGrouping::Company, ReservationGrouping::MarketSegment, ReservationGrouping::SalesPerson => 'lower('.$this->name($grouping).')',
            ReservationGrouping::ArrivalDate => 'stay.first_arrival',
            ReservationGrouping::Balance => 'case when coalesce(ledger.balance, 0) > 0 then 0 else 1 end',
            ReservationGrouping::RoomType => "lpad(row_type.position::text, 10, '0') || lower(row_type.name)",
            ReservationGrouping::RoomGroup => "lpad(row_group.position::text, 10, '0') || lower(row_group.name)",
            ReservationGrouping::HousekeepingStatus => "array_position(array['".implode("', '", array_column(HousekeepingStatus::cases(), 'value'))."']::text[], coalesce(row_bed_status.status, row_room_status.status)::text)",
            ReservationGrouping::MealTime => 'row_meal.starts_at::text || lower(row_meal.name)',
        };
    }

    /**
     * The name of a group that is a record, in SQL. The others are named from their key by `label()`.
     *
     * @return literal-string
     */
    private function name(ReservationGrouping $grouping): string
    {
        return match ($grouping) {
            ReservationGrouping::Property => self::PROPERTY_NAME,
            ReservationGrouping::Source => '(select booking_sources.name from booking_sources where booking_sources.id = reservations.booking_source_id)',
            ReservationGrouping::Company => '(select companies.name from companies where companies.id = reservations.company_id)',
            ReservationGrouping::MarketSegment => '(select market_segments.name from market_segments where market_segments.id = reservations.market_segment_id)',
            ReservationGrouping::SalesPerson => '(select users.name from users where users.id = reservations.sales_person_id)',
            ReservationGrouping::RoomType => 'row_type.name',
            ReservationGrouping::RoomGroup => 'row_group.name',
            ReservationGrouping::MealTime => 'row_meal.name',
            default => 'null::text',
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

    private function label(ReservationGrouping $grouping, string $key, ?string $name): string
    {
        if ($key === self::NO_ROOM) {
            return __('No room yet');
        }

        return $name ?? match ($grouping) {
            ReservationGrouping::Status => ReservationStatus::from($key)->label(),
            ReservationGrouping::Company => __('No company'),
            ReservationGrouping::MarketSegment => __('No market segment'),
            ReservationGrouping::SalesPerson => __('No sales person'),
            ReservationGrouping::ArrivalDate => $key === self::NO_VALUE ? __('No arrival date') : CarbonImmutable::parse($key)->format('d M Y'),
            ReservationGrouping::Balance => $key === self::OWING ? __('Owing') : __('Nothing owing'),
            ReservationGrouping::RoomGroup => __('No room group'),
            ReservationGrouping::HousekeepingStatus => HousekeepingStatus::tryFrom($key)?->label() ?? __('No status'),
            ReservationGrouping::MealTime => __('No meals'),
            default => '',
        };
    }
}
