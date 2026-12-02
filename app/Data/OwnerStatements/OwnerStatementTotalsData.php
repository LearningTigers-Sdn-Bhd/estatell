<?php

namespace App\Data\OwnerStatements;

use Spatie\LaravelData\Data;

class OwnerStatementTotalsData extends Data
{
    public function __construct(
        public string $revenue,
        public string $costs,
        public string $net,
        public string $ownerAmount,
        public string $operatorAmount,
    ) {}
}
