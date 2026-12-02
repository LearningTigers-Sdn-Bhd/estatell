<?php

namespace App\Data\OwnerStatements;

use Spatie\LaravelData\Data;

class OwnerForecastMonthData extends Data
{
    public function __construct(
        public string $month,
        public string $label,
        public int $nights,
        public string $revenue,
        public string $costs,
        public string $ownerAmount,
    ) {}
}
