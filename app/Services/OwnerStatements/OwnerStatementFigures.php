<?php

namespace App\Services\OwnerStatements;

use App\Enums\OwnerRevenueBase;
use Carbon\CarbonImmutable;

final readonly class OwnerStatementFigures
{
    /** @param list<OwnerStatementLineFigures> $lines */
    public function __construct(
        public CarbonImmutable $month,
        public OwnerRevenueBase $revenueBase,
        public array $lines,
        public string $revenue,
        public string $costs,
        public string $net,
        public string $ownerAmount,
        public string $operatorAmount,
    ) {}
}
