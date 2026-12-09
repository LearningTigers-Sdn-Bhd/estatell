<?php

namespace App\Services\Reports;

use App\Enums\SellUnit;
use App\Enums\StayType;
use App\Enums\UnitStatus;
use App\Models\Property;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The overnight unit nights of each date, counted in one query: how many (a room or a bed is one each), how many of
 * them are dorm beds, how many are on a complimentary rate plan, the adults and children who sleep them, and the booked price of the paid ones (the
 * nights' `amount`, before discounts). The statuses say which units count: the
 * ones that stayed for a past date, the ones that hold inventory for a forecast. See
 * docs/22-reports/04-history-and-forecast.md and 05-rooms-on-books.md.
 */
class BookedNightCounts
{
    /**
     * @param  list<UnitStatus>  $statuses
     * @return array<string, array{sold: int, beds: int, complimentary: int, pax: int, paid_amount: string}> Keyed by `Y-m-d`; a date with no night is not in the list.
     */
    public function between(Property $property, CarbonImmutable $from, CarbonImmutable $to, array $statuses): array
    {
        return DB::table('unit_nights')
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->join('room_types', 'room_types.id', '=', 'reservation_units.room_type_id')
            ->join('rate_plans', 'rate_plans.id', '=', 'unit_nights.rate_plan_id')
            ->where('reservation_units.property_id', $property->id)
            ->where('reservation_units.stay_type', StayType::Overnight->value)
            ->whereIn('reservation_units.status', array_map(fn (UnitStatus $status): string => $status->value, $statuses))
            ->whereBetween('unit_nights.date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('unit_nights.date')
            ->selectRaw('unit_nights.date as date, COUNT(*) as sold, COUNT(*) FILTER (WHERE room_types.sell_unit = ?) as beds, COUNT(*) FILTER (WHERE rate_plans.is_complimentary) as complimentary, SUM(reservation_units.adults + reservation_units.children) as pax, COALESCE(SUM(unit_nights.amount) FILTER (WHERE NOT rate_plans.is_complimentary), 0) as paid_amount', [SellUnit::Bed->value])
            ->get()
            ->mapWithKeys(fn (object $row): array => [CarbonImmutable::parse((string) $row->date)->toDateString() => [
                'sold' => (int) $row->sold,
                'beds' => (int) $row->beds,
                'complimentary' => (int) $row->complimentary,
                'pax' => (int) $row->pax,
                'paid_amount' => (string) $row->paid_amount,
            ]])
            ->all();
    }
}
