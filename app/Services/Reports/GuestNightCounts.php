<?php

namespace App\Services\Reports;

use App\Enums\SellUnit;
use App\Enums\StayType;
use App\Enums\UnitStatus;
use App\Models\Property;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The guests who slept at the property on each date, from the nights of the overnight units that stayed (CheckedIn and
 * CheckedOut), and the units that left on it. A room or a bed is one unit; pax is its adults and children.
 *
 * - Check-in is the first night of a unit, staying on is every later night, so the two add up to all the guests.
 * - Breakfast is a night on a rate plan that includes a meal period starting before 11:00, whatever its name.
 * - Check-out is a CheckedOut unit on its departure date; its guests do not sleep that night.
 *
 * Day use is not counted. See docs/22-reports/01-core-reports.md#daily-guest-figures.
 */
class GuestNightCounts
{
    private const string BREAKFAST_STARTS_BEFORE = '11:00';

    private const array NONE = [
        'checkin_rooms' => 0, 'checkin_pax' => 0, 'checkout_rooms' => 0, 'checkout_pax' => 0, 'staying_rooms' => 0, 'staying_pax' => 0,
        'pax' => 0, 'private_pax' => 0, 'breakfast_pax' => 0,
    ];

    /**
     * @return array<string, array{checkin_rooms: int, checkin_pax: int, checkout_rooms: int, checkout_pax: int, staying_rooms: int, staying_pax: int, pax: int, private_pax: int, breakfast_pax: int}> Keyed by `Y-m-d`, both dates included.
     */
    public function between(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $counts = [];

        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $counts[$date->toDateString()] = self::NONE;
        }

        foreach ($this->nights($property, $from, $to) as $row) {
            $date = CarbonImmutable::parse((string) $row->date)->toDateString();
            $counts[$date] = [
                ...$counts[$date],
                'checkin_rooms' => (int) $row->checkin_rooms,
                'checkin_pax' => (int) $row->checkin_pax,
                'staying_rooms' => (int) $row->rooms - (int) $row->checkin_rooms,
                'staying_pax' => (int) $row->pax - (int) $row->checkin_pax,
                'pax' => (int) $row->pax,
                'private_pax' => (int) $row->private_pax,
                'breakfast_pax' => (int) $row->breakfast_pax,
            ];
        }

        foreach ($this->checkOuts($property, $from, $to) as $row) {
            $date = CarbonImmutable::parse((string) $row->date)->toDateString();
            $counts[$date] = [...$counts[$date], 'checkout_rooms' => (int) $row->rooms, 'checkout_pax' => (int) $row->pax];
        }

        return $counts;
    }

    /**
     * @return Collection<int, stdClass>
     */
    private function nights(Property $property, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $breakfastPlans = DB::table('rate_plan_inclusions')
            ->join('meal_periods', 'meal_periods.id', '=', 'rate_plan_inclusions.meal_period_id')
            ->where('meal_periods.property_id', $property->id)
            ->where('meal_periods.starts_at', '<', self::BREAKFAST_STARTS_BEFORE)
            ->distinct()
            ->select('rate_plan_inclusions.rate_plan_id');

        $pax = 'reservation_units.adults + reservation_units.children';

        return DB::table('unit_nights')
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->join('room_types', 'room_types.id', '=', 'reservation_units.room_type_id')
            ->leftJoinSub($breakfastPlans, 'breakfast_plans', 'breakfast_plans.rate_plan_id', '=', 'unit_nights.rate_plan_id')
            ->where('reservation_units.property_id', $property->id)
            ->where('reservation_units.stay_type', StayType::Overnight->value)
            ->whereIn('reservation_units.status', [UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value])
            ->whereBetween('unit_nights.date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('unit_nights.date')
            ->selectRaw('unit_nights.date as date, COUNT(*) as rooms')
            ->selectRaw("SUM({$pax}) as pax")
            ->selectRaw('COUNT(*) FILTER (WHERE unit_nights.date = reservation_units.arrival_date) as checkin_rooms')
            ->selectRaw("SUM({$pax}) FILTER (WHERE unit_nights.date = reservation_units.arrival_date) as checkin_pax")
            ->selectRaw("SUM({$pax}) FILTER (WHERE room_types.sell_unit = ?) as private_pax", [SellUnit::Room->value])
            ->selectRaw("SUM({$pax}) FILTER (WHERE breakfast_plans.rate_plan_id IS NOT NULL) as breakfast_pax")
            ->get();
    }

    /**
     * @return Collection<int, stdClass>
     */
    private function checkOuts(Property $property, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return DB::table('reservation_units')
            ->where('property_id', $property->id)
            ->where('stay_type', StayType::Overnight->value)
            ->where('status', UnitStatus::CheckedOut->value)
            ->whereBetween('departure_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('departure_date')
            ->selectRaw('departure_date as date, COUNT(*) as rooms, SUM(adults + children) as pax')
            ->get();
    }
}
