<?php

namespace App\Services\Reports;

use App\Data\Reports\BookingPerformanceRow;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportTotals;
use App\Enums\BookingSourceType;
use App\Enums\ReportGroup;
use App\Enums\StayType;
use App\Enums\UnitStatus;
use App\Models\Property;
use App\Models\UnitNight;
use App\Services\Packages\BookedPriceSplit;
use App\Services\Packages\InclusionAllocator;
use App\Services\Reports\BookingPerformance\GroupLabel;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bookings made in the dates (by `reservations.created_at` in the property time zone), with their room nights, room
 * revenue (`unit_nights.amount` less the night's inclusions and price parts, as `InclusionAllocator` splits them when the night posts),
 * ADR (room revenue ÷ the nights not on a complimentary plan) and lead time, grouped by room type, source, rate plan, sales person, market segment, status or booking date.
 * Only overnight units count. A booking with units in two groups counts in both, and once in the total. Cancelled and
 * no-show units count only when grouped by status. Walk-ins arriving the day they are booked have no lead time. See
 * docs/22-reports/02-guest-list-and-daily-report.md#5-booking-performance. Each group tab is a `BookingPerformanceGrouping`
 * strategy chosen by `ReportGroup::bookingPerformanceGrouping()`.
 */
class BookingPerformanceReport implements HasTotals, Report
{
    public function __construct(private InclusionAllocator $inclusionAllocator, private BookedPriceSplit $bookedPriceSplit) {}

    /**
     * @param  list<int|string>|null  $rowKeys
     * @return list<BookingPerformanceRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $grouping = $filters->group ?? ReportGroup::RoomType;
        $strategy = app($grouping->bookingPerformanceGrouping());
        $units = $this->units($property, $filters, $grouping);
        $inclusions = $this->inclusionAmounts($property, array_values($units->pluck('unit_id')->map(intval(...))->all()));

        /** @var array<string, array{id: int|string|null, reservationIds: array<int, true>, nights: int, paidNights: int, revenue: BigDecimal, leadDays: int, leadUnits: int}> $buckets */
        $buckets = [];

        foreach ($units as $unit) {
            $id = $strategy->idOf($unit);
            $key = $grouping->value.':'.($id ?? 'none');
            $bucket = $buckets[$key] ?? ['id' => $id, 'reservationIds' => [], 'nights' => 0, 'paidNights' => 0, 'revenue' => BigDecimal::zero(), 'leadDays' => 0, 'leadUnits' => 0];
            $bucket['reservationIds'][(int) $unit->reservation_id] = true;
            $bucket['nights'] += (int) $unit->nights;
            $bucket['paidNights'] += (int) $unit->paid_nights;
            $bucket['revenue'] = $bucket['revenue']->plus((string) $unit->amount)->minus($inclusions[(int) $unit->unit_id] ?? BigDecimal::zero());

            if (! $unit->is_walk_in || (int) $unit->lead_days > 0) {
                $bucket['leadDays'] += (int) $unit->lead_days;
                $bucket['leadUnits']++;
            }

            $buckets[$key] = $bucket;
        }

        if ($rowKeys !== null) {
            $buckets = array_intersect_key($buckets, array_flip(array_map('strval', $rowKeys)));
        }

        $labels = $strategy->labels($property, array_values(array_filter(array_column($buckets, 'id'), fn (int|string|null $id): bool => $id !== null)));
        $rows = [];

        foreach ($buckets as $key => $bucket) {
            $id = $bucket['id'];
            $reservationIds = array_keys($bucket['reservationIds']);
            $label = $id === null ? new GroupLabel($strategy->noneLabel()) : ($labels[$id] ?? new GroupLabel(''));

            $rows[] = new BookingPerformanceRow(
                key: $key,
                grouping: $grouping,
                group: $label->name,
                bookings: count($reservationIds),
                room_nights: $bucket['nights'],
                revenue: (string) $bucket['revenue']->toScale(2, RoundingMode::HalfUp),
                adr: $this->adr($bucket['revenue'], $bucket['paidNights']),
                lead_time: $this->leadTime($bucket['leadDays'], $bucket['leadUnits']),
                source: $label->source,
                status: $label->status,
                reservationIds: $reservationIds,
                leadDays: $bucket['leadDays'],
                leadUnits: $bucket['leadUnits'],
                paidNights: $bucket['paidNights'],
            );
        }

        return $rows;
    }

    /**
     * Distinct bookings, so a booking in two rows counts once. ADR and lead time are worked out again from the sums.
     *
     * @param  list<BookingPerformanceRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        $revenue = array_reduce($rows, fn (BigDecimal $sum, BookingPerformanceRow $row): BigDecimal => $sum->plus($row->revenue), BigDecimal::zero());
        $nights = array_sum(array_map(fn (BookingPerformanceRow $row): int => $row->room_nights, $rows));
        $paidNights = array_sum(array_map(fn (BookingPerformanceRow $row): int => $row->paidNights, $rows));
        $reservationIds = array_unique(array_merge([], ...array_map(fn (BookingPerformanceRow $row): array => $row->reservationIds, $rows)));

        return new ReportTotals([
            'group' => null,
            'bookings' => count($reservationIds),
            'room_nights' => $nights,
            'revenue' => (string) $revenue->toScale(2, RoundingMode::HalfUp),
            'adr' => $this->adr($revenue, $paidNights),
            'lead_time' => $this->leadTime(
                array_sum(array_map(fn (BookingPerformanceRow $row): int => $row->leadDays, $rows)),
                array_sum(array_map(fn (BookingPerformanceRow $row): int => $row->leadUnits, $rows)),
            ),
        ]);
    }

    /**
     * One row per overnight unit of the bookings made in the dates, with its room nights and room revenue. The dates
     * are turned into the stored (app time zone) bounds, so the `created_at` index is used.
     *
     * @return Collection<int, object{unit_id: int, reservation_id: int, room_type_id: int, rate_plan_id: int|null, status: string, booking_source_id: int, sales_person_id: int|null, market_segment_id: int|null, company_id: int|null, booked_on: string, lead_days: int, is_walk_in: bool, nights: int, paid_nights: int, amount: string}>
     */
    private function units(Property $property, ReportFilters $filters, ReportGroup $grouping): Collection
    {
        $appTimeZone = config('app.timezone');
        $timeZone = $property->loadMissing('settings')->settings->time_zone ?? $appTimeZone;
        $start = CarbonImmutable::parse($filters->from, $timeZone)->startOfDay()->setTimezone($appTimeZone);
        $end = CarbonImmutable::parse($filters->to, $timeZone)->addDay()->startOfDay()->setTimezone($appTimeZone);

        $nights = DB::table('unit_nights')
            ->join('rate_plans', 'rate_plans.id', '=', 'unit_nights.rate_plan_id')
            ->groupBy('unit_nights.reservation_unit_id')
            ->selectRaw('unit_nights.reservation_unit_id, COUNT(*) as nights, COUNT(*) FILTER (WHERE NOT rate_plans.is_complimentary) as paid_nights, COALESCE(SUM(unit_nights.amount), 0) as amount');

        $bookedOn = '((reservations.created_at AT TIME ZONE ?) AT TIME ZONE ?)::date';

        /** @var Collection<int, object{unit_id: int, reservation_id: int, room_type_id: int, rate_plan_id: int|null, status: string, booking_source_id: int, sales_person_id: int|null, market_segment_id: int|null, company_id: int|null, booked_on: string, lead_days: int, is_walk_in: bool, nights: int, paid_nights: int, amount: string}> */
        return DB::table('reservation_units')
            ->join('reservations', 'reservations.id', '=', 'reservation_units.reservation_id')
            ->join('booking_sources', 'booking_sources.id', '=', 'reservations.booking_source_id')
            ->leftJoinSub($nights, 'nights', 'nights.reservation_unit_id', '=', 'reservation_units.id')
            ->where('reservation_units.property_id', $property->id)
            ->where('reservations.property_id', $property->id)
            ->where('reservation_units.stay_type', StayType::Overnight->value)
            ->where('reservations.created_at', '>=', $start->toDateTimeString())
            ->where('reservations.created_at', '<', $end->toDateTimeString())
            ->when($grouping !== ReportGroup::Status, fn ($query) => $query->whereIn('reservation_units.status', array_map(fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory())))
            ->selectRaw(
                "reservation_units.id as unit_id, reservation_units.reservation_id, reservation_units.room_type_id, reservation_units.rate_plan_id, reservation_units.status, reservations.booking_source_id, reservations.sales_person_id, reservations.market_segment_id, reservations.company_id, {$bookedOn} as booked_on, GREATEST(0, reservation_units.arrival_date - {$bookedOn}) as lead_days, (booking_sources.type = ?) as is_walk_in, COALESCE(nights.nights, 0) as nights, COALESCE(nights.paid_nights, 0) as paid_nights, COALESCE(nights.amount, 0) as amount",
                [$appTimeZone, $timeZone, $appTimeZone, $timeZone, BookingSourceType::WalkIn->value],
            )
            ->get();
    }

    /**
     * The inclusions (meals, activities) and price parts (tours by others) inside each unit's night amounts, which post to their own codes and are not
     * room revenue. Worked out as the night posts them: on the night's gross, with the first night of the unit taking
     * the once-a-stay inclusions. Only nights with inclusions or parts are read. By unit id.
     *
     * @param  list<int>  $unitIds
     * @return array<int, BigDecimal>
     */
    private function inclusionAmounts(Property $property, array $unitIds): array
    {
        if ($unitIds === []) {
            return [];
        }

        $currency = $property->loadMissing('settings')->settings->currency;
        $firstNights = UnitNight::query()->whereIn('reservation_unit_id', $unitIds)->groupBy('reservation_unit_id')->selectRaw('reservation_unit_id, MIN(date) as first_date')->pluck('first_date', 'reservation_unit_id');
        $amounts = [];

        UnitNight::query()
            ->whereIn('reservation_unit_id', $unitIds)
            ->where(fn ($nights) => $nights->whereHas('ratePlan.inclusions')->orWhereHas('priceParts'))
            ->with(['ratePlan.inclusions', 'priceParts', 'reservationUnit:id,adults,children'])
            ->each(function (UnitNight $night) use ($currency, $firstNights, &$amounts): void {
                $gross = Money::of($night->override_amount ?? BigDecimal::of($night->base_amount)->plus($night->extra_amount)->plus($night->supplement_amount), $currency);
                $first = $night->date->toDateString() === substr((string) $firstNights[$night->reservation_unit_id], 0, 10);
                $inclusions = $this->inclusionAllocator->total($currency, $night->ratePlan->inclusions, $night->reservationUnit->adults + $night->reservationUnit->children, $first);
                $taken = $inclusions->isGreaterThan($gross) ? $gross : $inclusions;
                $taken = $gross->minus($this->bookedPriceSplit->of($gross->minus($taken), $night->priceParts)['own']);
                $amounts[$night->reservation_unit_id] = ($amounts[$night->reservation_unit_id] ?? BigDecimal::zero())->plus($taken->getAmount());
            });

        return $amounts;
    }

    private function adr(BigDecimal $revenue, int $nights): ?string
    {
        return $nights === 0 ? null : (string) $revenue->dividedBy($nights, 2, RoundingMode::HalfUp);
    }

    private function leadTime(int $days, int $units): ?int
    {
        return $units === 0 ? null : BigDecimal::of($days)->dividedBy($units, 0, RoundingMode::HalfUp)->toInt();
    }
}
