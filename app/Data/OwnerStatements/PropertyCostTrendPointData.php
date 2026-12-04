<?php

namespace App\Data\OwnerStatements;

use Spatie\LaravelData\Data;

class PropertyCostTrendPointData extends Data
{
    public function __construct(
        public string $month,
        public string $label,
        public string $recurring,
        public string $oneOff,
    ) {}
}
