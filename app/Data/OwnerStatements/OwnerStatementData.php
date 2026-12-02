<?php

namespace App\Data\OwnerStatements;

use Spatie\LaravelData\Data;

class OwnerStatementData extends Data
{
    /**
     * @param  list<OwnerStatementOwnerLineData>  $lines
     * @param  array{revenue: string, costs: string, net: string, ownerAmount: string}  $totals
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
    ) {}
}
