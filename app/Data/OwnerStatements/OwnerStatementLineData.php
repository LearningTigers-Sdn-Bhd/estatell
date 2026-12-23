<?php

namespace App\Data\OwnerStatements;

use Spatie\LaravelData\Data;

class OwnerStatementLineData extends Data
{
    /**
     * @param  list<array{name: string, category: string, amount: string}>  $costs
     */
    public function __construct(
        public string $roomNumber,
        public string $roomTypeName,
        public string $ownedFrom,
        public string $ownedTo,
        public int $nights,
        public string $revenue,
        public array $costs,
        public string $costsTotal,
        public string $net,
        public string $sharePercent,
        public string $ownerAmount,
        public string $operatorAmount,
    ) {}
}
