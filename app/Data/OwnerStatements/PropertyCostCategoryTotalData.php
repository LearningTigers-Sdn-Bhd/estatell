<?php

namespace App\Data\OwnerStatements;

use Spatie\LaravelData\Data;

class PropertyCostCategoryTotalData extends Data
{
    public function __construct(
        public string $category,
        public string $label,
        public string $amount,
    ) {}
}
