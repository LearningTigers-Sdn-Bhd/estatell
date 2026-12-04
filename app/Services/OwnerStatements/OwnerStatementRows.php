<?php

namespace App\Services\OwnerStatements;

use App\Data\OwnerStatements\MonthOptionData;
use App\Data\OwnerStatements\OwnerStatementDetailData;
use App\Data\OwnerStatements\OwnerStatementLineData;
use App\Data\OwnerStatements\OwnerStatementRevisionData;
use App\Data\OwnerStatements\OwnerStatementRowData;
use App\Data\OwnerStatements\OwnerStatementTotalsData;
use App\Data\Property\CurrencyData;
use App\Data\Shared\BadgeData;
use App\Enums\OwnerPaymentStatus;
use App\Enums\OwnerRevenueBase;
use App\Enums\OwnerStatementRowStatus;
use App\Enums\OwnerStatementStatus;
use App\Enums\PropertyCostCategory;
use App\Enums\SellUnit;
use App\Enums\UnitOwnerKind;
use App\Enums\UnitStatus;
use App\Models\OwnerPayment;
use App\Models\OwnerStatement;
use App\Models\Property;
use App\Models\PropertyCost;
use App\Models\RoomOwnerContract;
use App\Models\UnitOwner;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\UnitOwners\UnitOwnerScope;
use Brick\Math\BigDecimal;
use Brick\Money\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * @phpstan-type SnapshotCost array{name: string, category: string, amount: string}
 * @phpstan-type SnapshotLine array{room_number: string, room_type: string, owned_from: string, owned_to: string, nights: int, revenue: string, costs: list<SnapshotCost>, costs_total: string, net: string, share_percent: string, owner_amount: string}
 * @phpstan-type SnapshotTotals array{revenue: string, costs: string, net: string, owner_amount: string}
 * @phpstan-type Snapshot array{version: int, property: array{name: string, code: string}, owner: array{name: string, kind: string}, month: string, currency: string, revenue_base: string, lines: list<SnapshotLine>, totals: SnapshotTotals}
 */
class OwnerStatementRows
{
    public function __construct(
        private readonly CurrentBusinessDate $businessDate,
        private readonly OwnerStatementCalculator $calculator,
    ) {}

    public static function parseMonth(mixed $month): ?CarbonImmutable
    {
        if (! is_string($month) || ! preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D', $month) || str_starts_with($month, '0000-')) {
            return null;
        }

        return CarbonImmutable::parse($month.'-01');
    }

    public static function isCompleted(CarbonImmutable $month, CarbonImmutable $businessDate): bool
    {
        return $month->startOfMonth()->lt($businessDate->startOfMonth());
    }

    public static function latestIssued(Property $property, UnitOwner $owner, CarbonImmutable $month): ?OwnerStatement
    {
        return OwnerStatement::query()->where('property_id', $property->id)->where('unit_owner_id', $owner->id)
            ->forMonth($month)->issued()->first();
    }

    /** @return Collection<int, RoomOwnerContract> */
    public static function monthContracts(UnitOwnerScope $scope, CarbonImmutable $month): Collection
    {
        return $scope->contracts()->filter(fn (RoomOwnerContract $contract): bool => $contract->starts_on->lte($month->endOfMonth())
            && ($contract->ends_on === null || $contract->ends_on->gte($month->startOfMonth())));
    }

    /** @return Builder<RoomOwnerContract> */
    private function contracts(Property $property): Builder
    {
        return RoomOwnerContract::query()->where('property_id', $property->id)
            ->whereHas('room', fn (Builder $rooms) => $rooms->where('property_id', $property->id)
                ->whereHas('roomType', fn (Builder $types) => $types->where('property_id', $property->id)->where('sell_unit', SellUnit::Room)));
    }

    /** @return Collection<int, UnitOwner> */
    public function owners(Property $property, CarbonImmutable $month): Collection
    {
        $contracts = $this->contracts($property)->where('starts_on', '<=', $month->endOfMonth()->toDateString())
            ->where(fn (Builder $ends) => $ends->whereNull('ends_on')->orWhere('ends_on', '>=', $month->toDateString()));

        return $property->unitOwners()->whereIn('id', $contracts->select('unit_owner_id'))->orderBy('name')->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, UnitOwner>  $owners
     * @return list<OwnerStatementRowData>
     */
    public function rows(Property $property, CarbonImmutable $month, CarbonImmutable $businessDate, Collection $owners): array
    {
        $issued = OwnerStatement::query()->where('property_id', $property->id)->forMonth($month)->issued()->get()->keyBy('unit_owner_id');
        $payments = OwnerPayment::query()->where('property_id', $property->id)->where('month', $month->toDateString())->get()->keyBy('unit_owner_id');
        $context = $this->calculator->context($property->id, $month);

        return array_values($owners->map(function (UnitOwner $owner) use ($month, $businessDate, $issued, $payments, $context): OwnerStatementRowData {
            $scope = UnitOwnerScope::forOwner($owner);
            $figures = $this->calculator->statement($scope, $month, $context);
            $snapshot = $issued->get($owner->id);
            $units = self::monthContracts($scope, $month)->map(fn (RoomOwnerContract $contract): string => $contract->room->number)
                ->unique()->sort(SORT_NATURAL)->all();

            return new OwnerStatementRowData(
                unitOwnerId: $owner->id,
                ownerName: $owner->name,
                kind: $owner->kind,
                units: array_values($units),
                revenue: $figures->revenue,
                costs: $figures->costs,
                ownerAmount: $figures->ownerAmount,
                operatorAmount: $figures->operatorAmount,
                status: $this->status($month, $businessDate, $snapshot, $this->differences($figures, $snapshot)),
                payment: $snapshot === null ? null : $this->paymentBadge($payments->has($owner->id) ? $payments[$owner->id]->status : OwnerPaymentStatus::Pending),
                revision: $snapshot?->revision,
                issuedAt: $snapshot?->issued_at->toDateString(),
            );
        })->all());
    }

    private function paymentBadge(OwnerPaymentStatus $status): BadgeData
    {
        return new BadgeData($status->value, $status->label(), $status->tone());
    }

    /** @return array<string, mixed>|null */
    public function index(Property $property, mixed $requestedMonth): ?array
    {
        $businessDate = $this->businessDate->date($property) ?? now($property->settings?->time_zone);
        $current = $businessDate->startOfMonth();
        $lastCompleted = $current->subMonth();
        $firstContract = $this->contracts($property)->orderBy('starts_on')->first();
        $first = $firstContract?->starts_on->startOfMonth() ?? $lastCompleted;
        $month = $requestedMonth === null ? $lastCompleted : self::parseMonth($requestedMonth);

        if ($month === null || $month->gt($current) || ($requestedMonth !== null && $month->lt($first) && ! $month->eq($lastCompleted))) {
            return null;
        }

        $months = [];
        for ($option = $current; $option->gte($first); $option = $option->subMonth()) {
            $months[] = new MonthOptionData($option->format('Y-m'), $option->translatedFormat('F Y'), $option->eq($current));
        }
        if ($lastCompleted->lt($first)) {
            $months[] = new MonthOptionData($lastCompleted->format('Y-m'), $lastCompleted->translatedFormat('F Y'), false);
        }

        $owners = $this->owners($property, $month);
        $rows = $this->rows($property, $month, $businessDate, $owners);

        return [
            'month' => $month->format('Y-m'),
            'defaultMonth' => $lastCompleted->format('Y-m'),
            'months' => $months,
            'rows' => $rows,
            'totals' => $this->totals($rows),
            'unconfirmedNights' => self::isCompleted($month, $businessDate) ? $this->unconfirmedNights($owners, $month) : 0,
            'costCount' => PropertyCost::query()->where('property_id', $property->id)->appliesToMonth($month)->count(),
            'currency' => CurrencyData::forProperty($property),
            'statuses' => $this->badges(),
        ];
    }

    /** @return array<string, mixed>|null */
    public function detail(Property $property, UnitOwner $owner, CarbonImmutable $month, ?int $requestedRevision): ?array
    {
        $businessDate = $this->businessDate->date($property) ?? now($property->settings?->time_zone);
        if ($month->gt($businessDate->startOfMonth())) {
            return null;
        }

        $revisions = OwnerStatement::query()->where('property_id', $property->id)->where('unit_owner_id', $owner->id)
            ->forMonth($month)->with('issuer:id,name')->orderByDesc('revision')->get();
        $latest = $revisions->firstWhere('status', OwnerStatementStatus::Issued);
        $selected = $requestedRevision === null ? $latest : $revisions->firstWhere('revision', $requestedRevision);
        $scope = UnitOwnerScope::forOwner($owner);

        if (($requestedRevision !== null && $selected === null)
            || ($selected === null && self::monthContracts($scope, $month)->isEmpty())) {
            return null;
        }

        $currency = $selected->currency ?? $property->settings?->currency->getCurrencyCode();
        $differences = null;
        if ($selected === null) {
            $figures = $this->calculator->statement($scope, $month);
            $snapshot = self::snapshot($property, $owner, $figures, $currency ?? '');
            $operatorAmount = $figures->operatorAmount;
        } else {
            /** @var Snapshot $snapshot */
            $snapshot = $selected->snapshot;
            $operatorAmount = $selected->operator_amount;
            if ($selected->revision === $latest?->revision) {
                $differences = $this->differences($this->calculator->statement($scope, $month), $latest);
            }
        }

        $totals = $snapshot['totals'];

        return [
            'statement' => new OwnerStatementDetailData(
                owner: ['id' => $owner->id, 'name' => $snapshot['owner']['name'], 'kind' => UnitOwnerKind::from($snapshot['owner']['kind'])],
                month: $month->format('Y-m'),
                status: $this->status($month, $businessDate, $latest, $differences),
                revenueBase: OwnerRevenueBase::from($snapshot['revenue_base']),
                lines: array_map($this->lineData(...), $snapshot['lines']),
                totals: ['revenue' => $totals['revenue'], 'costs' => $totals['costs'], 'net' => $totals['net'], 'ownerAmount' => $totals['owner_amount']],
                operatorAmount: $operatorAmount,
                revisions: array_values($revisions->map(fn (OwnerStatement $revision): OwnerStatementRevisionData => new OwnerStatementRevisionData(
                    $revision->revision, $revision->status, $revision->issued_at->toDateString(), $revision->issuer?->name,
                ))->all()),
                isDraft: $selected === null,
                outOfDate: $differences !== null,
                differences: $differences,
            ),
            'currency' => $currency === null ? null : CurrencyData::fromCurrency(Currency::of($currency)),
            'statuses' => $this->badges(),
            'monthLabel' => $month->translatedFormat('F Y'),
            'revenueBaseLabel' => OwnerRevenueBase::from($snapshot['revenue_base'])->label(),
            'selectedRevision' => $selected?->revision,
            'latestRevision' => $latest?->revision,
        ];
    }

    /** @param array{revenue: string, costs: string, ownerAmount: string}|null $differences */
    private function status(CarbonImmutable $month, CarbonImmutable $businessDate, ?OwnerStatement $issued, ?array $differences): OwnerStatementRowStatus
    {
        return match (true) {
            ! self::isCompleted($month, $businessDate) => OwnerStatementRowStatus::InProgress,
            $issued === null => OwnerStatementRowStatus::NotIssued,
            $differences !== null => OwnerStatementRowStatus::OutOfDate,
            default => OwnerStatementRowStatus::Issued,
        };
    }

    /** @return array{revenue: string, costs: string, ownerAmount: string}|null */
    private function differences(OwnerStatementFigures $figures, ?OwnerStatement $issued): ?array
    {
        if ($issued === null) {
            return null;
        }

        /** @var Snapshot $snapshot */
        $snapshot = $issued->snapshot;
        $totals = $snapshot['totals'];
        $revenue = BigDecimal::of($figures->revenue)->minus($totals['revenue']);
        $costs = BigDecimal::of($figures->costs)->minus($totals['costs']);
        $owner = BigDecimal::of($figures->ownerAmount)->minus($totals['owner_amount']);

        return $revenue->isZero() && $costs->isZero() && $owner->isZero()
            ? null
            : ['revenue' => (string) $revenue, 'costs' => (string) $costs, 'ownerAmount' => (string) $owner];
    }

    /** @param list<OwnerStatementRowData> $rows */
    private function totals(array $rows): OwnerStatementTotalsData
    {
        $revenue = $costs = $owner = $operator = BigDecimal::of('0.00');
        foreach ($rows as $row) {
            $revenue = $revenue->plus($row->revenue);
            $costs = $costs->plus($row->costs);
            $owner = $owner->plus($row->ownerAmount);
            $operator = $operator->plus($row->operatorAmount);
        }

        return new OwnerStatementTotalsData((string) $revenue, (string) $costs, (string) $revenue->minus($costs), (string) $owner, (string) $operator);
    }

    /** @param Collection<int, UnitOwner> $owners */
    private function unconfirmedNights(Collection $owners, CarbonImmutable $month): int
    {
        return $owners->sum(fn (UnitOwner $owner): int => UnitOwnerScope::forOwner($owner)->nights()
            ->where('reservation_units.status', UnitStatus::Confirmed->value)
            ->whereBetween('unit_nights.date', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            ->count());
    }

    /** @return array<string, BadgeData> */
    private function badges(): array
    {
        $badges = [];
        foreach (OwnerStatementRowStatus::cases() as $status) {
            $badges[$status->value] = new BadgeData($status->value, $status->label(), $status->tone());
        }

        return $badges;
    }

    /** @param SnapshotLine $line */
    private function lineData(array $line): OwnerStatementLineData
    {
        return new OwnerStatementLineData(
            roomNumber: $line['room_number'],
            roomTypeName: $line['room_type'],
            ownedFrom: $line['owned_from'],
            ownedTo: $line['owned_to'],
            nights: $line['nights'],
            revenue: $line['revenue'],
            costs: array_map(fn (array $cost): array => [
                'name' => $cost['name'],
                'category' => PropertyCostCategory::from($cost['category']),
                'amount' => $cost['amount'],
            ], $line['costs']),
            costsTotal: $line['costs_total'],
            net: $line['net'],
            sharePercent: $line['share_percent'],
            ownerAmount: $line['owner_amount'],
            operatorAmount: (string) BigDecimal::of($line['net'])->minus($line['owner_amount']),
        );
    }

    /** @return Snapshot */
    public static function snapshot(Property $property, UnitOwner $owner, OwnerStatementFigures $figures, string $currency): array
    {
        return [
            'version' => 1,
            'property' => ['name' => $property->name, 'code' => $property->code],
            'owner' => ['name' => $owner->name, 'kind' => $owner->kind->value],
            'month' => $figures->month->toDateString(),
            'currency' => $currency,
            'revenue_base' => $figures->revenueBase->value,
            'lines' => array_map(fn (OwnerStatementLineFigures $line): array => [
                'room_number' => $line->room->number,
                'room_type' => $line->room->roomType->name,
                'owned_from' => $line->ownedFrom->toDateString(),
                'owned_to' => $line->ownedTo->toDateString(),
                'nights' => $line->nights,
                'revenue' => $line->revenue,
                'costs' => array_map(fn (array $cost): array => [
                    'name' => $cost['name'],
                    'category' => $cost['category']->value,
                    'amount' => $cost['amount'],
                ], $line->costs),
                'costs_total' => $line->costsTotal,
                'net' => $line->net,
                'share_percent' => $line->sharePercent,
                'owner_amount' => $line->ownerAmount,
                'bookings' => $line->bookings,
            ], $figures->lines),
            'totals' => ['revenue' => $figures->revenue, 'costs' => $figures->costs, 'net' => $figures->net, 'owner_amount' => $figures->ownerAmount],
        ];
    }
}
