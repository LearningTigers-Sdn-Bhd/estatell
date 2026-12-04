<?php

namespace App\Data\OwnerStatements;

use Spatie\LaravelData\Data;

class PropertyCostUnitTotalData extends Data
{
    public function __construct(
        public int $roomId,
        public string $number,
        public string $amount,
    ) {}
}
