<?php

namespace App\Services\Reservations;

use App\Enums\ReservationGrouping;
use App\Enums\StayType;
use App\Enums\UnitStatus;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Turns the list query of `ReservationDirectory` into one row per room or bed (a reservation unit), for the groupings by
 * a room field. Grouped by meal time, a unit has one row for each meal its rate plan includes.
 *
 * The room of a unit is the one of its last night on or before the list's date, so the date's night while the guest
 * stays and the last night on the departure day. A guest still to arrive has the room of the first night. See
 * docs/12-reservations/18-list-views.md#phase-4-group-by.
 */
class ReservationRoomRows
{
    /**
     * Join the units to the query, each with its room, type, room group, housekeeping status and, by meal time, its meals.
     * Units that hold inventory count; a reservation with none keeps its other units, like the list.
     *
     * @param  Builder<Reservation>  $query
     * @param  Builder<ReservationUnit>  $units  The units the list is about.
     * @param  array<int, string>  $dates  The list's date of each property, `Y-m-d`, by property id. In group mode
     *                                     each property has its own business date. Empty for a list of no property.
     */
    public function join(Builder $query, Builder $units, ReservationGrouping $grouping, array $dates): void
    {
        $night = DB::table('unit_nights')
            ->leftJoin('beds', 'beds.id', '=', 'unit_nights.bed_id')
            ->whereColumn('unit_nights.reservation_unit_id', 'room_unit.id')
            ->selectRaw('coalesce(unit_nights.room_id, beds.room_id) as room_id, beds.id as bed_id, beds.label as bed_label')
            ->when(
                count(array_unique($dates)) === 1,
                fn (QueryBuilder $nights) => $nights->orderByRaw('(unit_nights.date <= ?::date) desc, abs(unit_nights.date - ?::date)', [reset($dates), reset($dates)]),
                fn (QueryBuilder $nights) => $nights->orderByRaw(
                    '(unit_nights.date <= (?::date[])[array_position(?::bigint[], room_unit.property_id)]) desc, abs(unit_nights.date - (?::date[])[array_position(?::bigint[], room_unit.property_id)])',
                    [...$this->dateArrays($dates), ...$this->dateArrays($dates)],
                ),
            )
            ->limit(1);

        $query
            ->joinSub($units->select('reservation_units.*'), 'room_unit', 'room_unit.reservation_id', '=', 'reservations.id')
            ->where(fn (Builder $rows) => $rows
                ->whereIn('room_unit.status', UnitStatus::holdingInventory())
                ->orWhere('stay.live_units', 0))
            ->leftJoinLateral($night, 'room_night')
            ->leftJoin('unit_day_uses as room_day_use', 'room_day_use.reservation_unit_id', '=', 'room_unit.id')
            ->leftJoin('rooms as row_room', 'row_room.id', '=', DB::raw('coalesce(room_night.room_id, room_day_use.room_id)'))
            ->leftJoin('room_types as row_type', 'row_type.id', '=', DB::raw('coalesce(row_room.room_type_id, room_unit.room_type_id)'))
            ->leftJoin('room_groups as row_group', 'row_group.id', '=', 'row_room.room_group_id')
            ->leftJoin('room_statuses as row_room_status', 'row_room_status.room_id', '=', 'row_room.id')
            ->leftJoin('bed_statuses as row_bed_status', 'row_bed_status.bed_id', '=', 'room_night.bed_id');

        if ($grouping === ReservationGrouping::MealTime) {
            $meals = DB::table('rate_plan_inclusions')->whereNotNull('meal_period_id')->distinct()->select(['rate_plan_id', 'meal_period_id']);

            $query
                ->leftJoinSub($meals, 'row_inclusion', fn (JoinClause $join): QueryBuilder => $join
                    ->on('row_inclusion.rate_plan_id', '=', 'room_unit.rate_plan_id')
                    ->where('room_unit.stay_type', '!=', StayType::DayUse->value))
                ->leftJoin('meal_periods as row_meal', 'row_meal.id', '=', 'row_inclusion.meal_period_id');
        }
    }

    /**
     * The dates of several properties as two Postgres array literals, the dates then the property ids in the same order,
     * so the SQL picks the date of the room's property.
     *
     * @param  array<int, string>  $dates
     * @return array{0: string, 1: string}
     */
    private function dateArrays(array $dates): array
    {
        return ['{'.implode(',', $dates).'}', '{'.implode(',', array_keys($dates)).'}'];
    }

    /**
     * Select what a room row shows of its unit: `row_unit_id`, `row_assigned` (the room number or bed label, null with
     * none) and `row_room_type` (the type of that room, or the booked type with none).
     *
     * @param  Builder<Reservation>  $query  A query that went through `join()`.
     */
    public function select(Builder $query): void
    {
        $query->addSelect([
            'room_unit.id as row_unit_id',
            DB::raw('coalesce(room_night.bed_label, row_room.number) as row_assigned'),
            'row_type.name as row_room_type',
        ]);
    }
}
