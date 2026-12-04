<?php

namespace App\Services\OwnerStatements;

use App\Enums\BookingSourceType;
use App\Enums\OwnerRevenueBase;
use App\Models\PropertySetting;
use App\Services\UnitOwners\UnitOwnerScope;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;

class OwnerStatementCalculator
{
    public function __construct(private readonly CostAllocator $costAllocator = new CostAllocator) {}

    /** What every owner of the property shares in the month. Pass it to `statement()` to read it once for many owners. */
    public function context(int $propertyId, CarbonImmutable $month, ?OwnerRevenueBase $base = null): MonthContext
    {
        return $this->costAllocator->prepare($propertyId, $month->startOfMonth(), $base ?? $this->revenueBase($propertyId));
    }

    private function revenueBase(int $propertyId): OwnerRevenueBase
    {
        return PropertySetting::query()->where('property_id', $propertyId)->value('owner_revenue_base')
            ?? OwnerRevenueBase::BeforeOta;
    }

    public function statement(UnitOwnerScope $scope, CarbonImmutable $month, ?MonthContext $context = null, bool $withBookings = false): OwnerStatementFigures
    {
        $month = $month->startOfMonth();
        $lastDay = $month->addMonth()->subDay();
        $propertyId = $scope->propertyId();
        $context ??= $this->context($propertyId, $month);
        $base = $context->base;

        $contracts = $scope->contracts();
        $windows = [];
        foreach ($contracts as $contract) {
            $from = max($month, $contract->starts_on->shiftTimezone($month->getTimezone()));
            $to = min($lastDay, $contract->ends_on?->shiftTimezone($month->getTimezone()) ?? $lastDay);
            if ($from <= $to) {
                $windows[$contract->id] = [
                    'from' => $from,
                    'to' => $to,
                    'roomId' => $contract->room_id,
                    'heldDays' => (int) $from->diffInDays($to) + 1,
                ];
            }
        }

        $booked = $windows === [] ? [] : $this->booked($scope, $month, $lastDay, $base, array_keys($windows));
        $bookings = $withBookings && $windows !== [] ? $this->bookings($scope, $month, $lastDay, $base, array_keys($windows)) : [];
        $costsByOwnership = $this->costAllocator->allocate($context, $windows);
        $lines = [];
        $totalRevenue = $totalCosts = $totalOwner = BigInteger::zero();

        foreach ($contracts as $contract) {
            $window = $windows[$contract->id] ?? null;
            if ($window === null) {
                continue;
            }

            $booking = $booked[$contract->id] ?? null;
            $revenue = BigDecimal::of((string) ($booking->revenue ?? '0'))
                ->toScale(2, RoundingMode::HalfUp)->getUnscaledValue();
            $costs = [];
            $costsTotal = BigInteger::zero();
            foreach ($costsByOwnership[$contract->id] ?? [] as $cost) {
                $costsTotal = $costsTotal->plus($cost['cents']);
                $costs[] = [
                    'name' => $cost['name'],
                    'category' => $cost['category'],
                    'amount' => self::money($cost['cents']),
                ];
            }

            $net = $revenue->minus($costsTotal);
            $shareBasisPoints = BigDecimal::of($contract->owner_share_percent)->toScale(2, RoundingMode::Unnecessary)->getUnscaledValue();
            $ownerAmount = $net->multipliedBy($shareBasisPoints)->dividedBy(10_000, RoundingMode::HalfUp);

            $lines[] = new OwnerStatementLineFigures(
                room: $contract->room,
                ownedFrom: $window['from'],
                ownedTo: $window['to'],
                nights: (int) ($booking->nights ?? 0),
                revenue: self::money($revenue),
                costs: $costs,
                costsTotal: self::money($costsTotal),
                net: self::money($net),
                sharePercent: $contract->owner_share_percent,
                ownerAmount: self::money($ownerAmount),
                ownershipId: $contract->id,
                bookings: $bookings[$contract->id] ?? [],
            );
            $totalRevenue = $totalRevenue->plus($revenue);
            $totalCosts = $totalCosts->plus($costsTotal);
            $totalOwner = $totalOwner->plus($ownerAmount);
        }

        $totalNet = $totalRevenue->minus($totalCosts);

        return new OwnerStatementFigures(
            month: $month,
            revenueBase: $base,
            lines: $lines,
            revenue: self::money($totalRevenue),
            costs: self::money($totalCosts),
            net: self::money($totalNet),
            ownerAmount: self::money($totalOwner),
            operatorAmount: self::money($totalNet->minus($totalOwner)),
        );
    }

    /** @return list<OwnerStatementFigures> */
    public function forecast(UnitOwnerScope $scope, CarbonImmutable $from, int $months): array
    {
        $forecast = [];
        $firstMonth = $from->startOfMonth();
        $base = $this->revenueBase($scope->propertyId());

        for ($offset = 0; $offset < $months; $offset++) {
            $month = $firstMonth->addMonths($offset);
            $forecast[] = $this->statement($scope, $month, $this->context($scope->propertyId(), $month, $base));
        }

        return $forecast;
    }

    /**
     * @param  list<int>  $ownershipIds
     * @return array<int, object{nights: int, revenue: string}>
     */
    private function booked(UnitOwnerScope $scope, CarbonImmutable $month, CarbonImmutable $lastDay, OwnerRevenueBase $base, array $ownershipIds): array
    {
        $propertyId = $scope->propertyId();
        $nights = $scope->nights()
            ->whereIntegerInRaw('room_owner_contracts.id', $ownershipIds)
            ->whereBetween('unit_nights.date', [$month->toDateString(), $lastDay->toDateString()])
            ->select('room_owner_contracts.id as ownership_id')
            ->selectRaw('count(*) as nights')
            ->groupBy('room_owner_contracts.id');

        $nights->selectRaw('sum('.$this->revenueExpression($nights, $base, $propertyId).') as revenue');

        /** @var array<int, object{nights: int, revenue: string}> */
        return $nights->get()->keyBy('ownership_id')->all();
    }

    /**
     * The revenue of a night in the statement's base. After OTA it joins the booking source for its commission, so call
     * it once per query.
     *
     * @return literal-string
     */
    private function revenueExpression(Builder $nights, OwnerRevenueBase $base, int $propertyId): string
    {
        if ($base !== OwnerRevenueBase::AfterOta) {
            return 'unit_nights.amount';
        }

        $nights->leftJoin('reservations', fn (JoinClause $join) => $join
            ->on('reservations.id', '=', 'reservation_units.reservation_id')
            ->where('reservations.property_id', $propertyId))
            ->leftJoin('booking_sources', fn (JoinClause $join) => $join
                ->on('booking_sources.id', '=', 'reservations.booking_source_id')
                ->where('booking_sources.property_id', $propertyId)
                ->where('booking_sources.type', BookingSourceType::Ota->value));

        return 'unit_nights.amount * (1 - coalesce(booking_sources.ota_commission_percent, 0) * 0.01)';
    }

    /**
     * The bookings behind each ownership's nights in the month: dates, head count and the revenue of the nights that
     * fall in the month. Counts and dates only, never a guest, code or note.
     *
     * @param  list<int>  $ownershipIds
     * @return array<int, list<array{arrival: string, departure: string, guests: int, amount: string}>>
     */
    private function bookings(UnitOwnerScope $scope, CarbonImmutable $month, CarbonImmutable $lastDay, OwnerRevenueBase $base, array $ownershipIds): array
    {
        $rows = $scope->nights()
            ->whereIntegerInRaw('room_owner_contracts.id', $ownershipIds)
            ->whereBetween('unit_nights.date', [$month->toDateString(), $lastDay->toDateString()]);
        $revenue = $this->revenueExpression($rows, $base, $scope->propertyId());
        $columns = ['room_owner_contracts.id', 'reservation_units.id', 'reservation_units.arrival_date', 'reservation_units.departure_date', 'reservation_units.adults', 'reservation_units.children'];

        $bookings = [];
        foreach ($rows->select('room_owner_contracts.id as ownership_id', 'reservation_units.arrival_date', 'reservation_units.departure_date', 'reservation_units.adults', 'reservation_units.children')
            ->selectRaw("sum($revenue) as revenue")
            ->groupBy($columns)
            ->orderBy('reservation_units.arrival_date')->orderBy('reservation_units.id')
            ->get() as $row) {
            $bookings[$row->ownership_id][] = [
                'arrival' => substr((string) $row->arrival_date, 0, 10),
                'departure' => substr((string) $row->departure_date, 0, 10),
                'guests' => (int) $row->adults + (int) $row->children,
                'amount' => (string) BigDecimal::of((string) $row->revenue)->toScale(2, RoundingMode::HalfUp),
            ];
        }

        return $bookings;
    }

    private static function money(BigInteger $cents): string
    {
        return (string) BigDecimal::ofUnscaledValue($cents, 2);
    }
}
