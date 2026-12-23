<?php

namespace App\Data\OwnerStatements;

use App\Enums\OwnerRevenueBase;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Spatie\LaravelData\Data;

/**
 * A made-up booking split with the property's statement settings, shown beside them. It follows the steps of
 * docs/37-owner-statements/02-calculation.md but is never issued or stored.
 */
class StatementExampleData extends Data
{
    private const string REVENUE = '1000.00';

    private const string COSTS = '100.00';

    /**
     * @param  string|null  $sourceName  The OTA whose commission is deducted. Null when nothing is deducted.
     */
    public function __construct(
        public string $roomRevenue,
        public ?string $sourceName,
        public string $commissionPercent,
        public string $commission,
        public string $costs,
        public string $net,
        public string $ownerAmount,
        public string $operatorAmount,
    ) {}

    /**
     * @param  list<OtaCommissionRowData>  $otaSources
     */
    public static function forSettings(OwnerRevenueBase $base, string $sharePercent, array $otaSources): self
    {
        $source = $base === OwnerRevenueBase::AfterOta
            ? array_find($otaSources, fn (OtaCommissionRowData $source): bool => (float) $source->percent > 0)
            : null;

        $commission = self::percentOf(BigDecimal::of(self::REVENUE), $source->percent ?? '0');
        $net = BigDecimal::of(self::REVENUE)->minus($commission)->minus(self::COSTS);
        $ownerAmount = self::percentOf($net, $sharePercent);

        return new self(
            roomRevenue: self::REVENUE,
            sourceName: $source?->name,
            commissionPercent: $source->percent ?? '0.00',
            commission: (string) $commission,
            costs: self::COSTS,
            net: (string) $net,
            ownerAmount: (string) $ownerAmount,
            operatorAmount: (string) $net->minus($ownerAmount),
        );
    }

    private static function percentOf(BigDecimal $amount, string $percent): BigDecimal
    {
        return $amount->multipliedBy($percent)->dividedBy(100, 2, RoundingMode::HalfUp);
    }
}
