<?php

namespace App\Data\OwnerStatements;

use App\Enums\OwnerRevenueBase;
use App\Models\OwnerStatement;
use App\Services\OwnerStatements\StatementBreakdown;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * @phpstan-type SnapshotLine array{room_number: string, room_type: string, owned_from: string, owned_to: string, nights: int, revenue: string, costs: list<array{name: string, category: string, amount: string}>, costs_total: string, net: string, share_percent: string, owner_amount: string, bookings?: list<array{arrival: string, departure: string, guests: int, amount: string}>}
 * @phpstan-type Snapshot array{property: array{name: string}, owner: array{name: string}, month: string, revenue_base: string, lines: list<SnapshotLine>, totals: array{revenue: string, costs: string, net: string, owner_amount: string}}
 */
class OwnerStatementData extends Data
{
    /**
     * @param  list<OwnerStatementOwnerLineData>  $lines
     * @param  array{revenue: string, costs: string, net: string, ownerAmount: string, ownerRevenue: string, ownerCosts: string, hostCosts: string}  $totals
     * @param  list<array{category: string, label: string, amount: string}>  $expenses
     */
    public function __construct(
        public string $propertyName,
        public string $ownerName,
        public string $month,
        public string $monthLabel,
        public string $revenueBaseLabel,
        public array $lines,
        public array $totals,
        public string $issuedAt,
        public bool $revised,
        public array $expenses,
        public ?string $perUnitNet,
        public ?int $reservations,
    ) {}

    public static function fromModel(OwnerStatement $statement): self
    {
        /** @var Snapshot $snapshot */
        $snapshot = $statement->snapshot;
        $month = CarbonImmutable::parse($snapshot['month']);

        return new self(
            propertyName: $snapshot['property']['name'],
            ownerName: $snapshot['owner']['name'],
            month: $month->format('Y-m'),
            monthLabel: $month->translatedFormat('F Y'),
            revenueBaseLabel: OwnerRevenueBase::from($snapshot['revenue_base'])->label(),
            lines: array_map(OwnerStatementOwnerLineData::fromSnapshot(...), $snapshot['lines']),
            totals: [
                'revenue' => $snapshot['totals']['revenue'],
                'costs' => $snapshot['totals']['costs'],
                'net' => $snapshot['totals']['net'],
                'ownerAmount' => $snapshot['totals']['owner_amount'],
                ...StatementBreakdown::borne($snapshot['lines']),
            ],
            issuedAt: $statement->issued_at->toIso8601String(),
            revised: $statement->revision > 1,
            expenses: StatementBreakdown::expenses($snapshot['lines']),
            perUnitNet: count($snapshot['lines']) > 1 ? StatementBreakdown::perUnit($snapshot['totals']['owner_amount'], count($snapshot['lines'])) : null,
            reservations: collect($snapshot['lines'])->every(fn (array $line): bool => isset($line['bookings']))
                ? (int) collect($snapshot['lines'])->sum(fn (array $line): int => count($line['bookings'] ?? []))
                : null,
        );
    }
}
