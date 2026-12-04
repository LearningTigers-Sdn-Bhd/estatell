<?php

namespace App\Data\OwnerStatements;

use Spatie\LaravelData\Data;

/** The cost dashboard for one month: headline figures, the split by category, and the trend leading up to it. */
class PropertyCostSummaryData extends Data
{
    /**
     * @param  list<PropertyCostCategoryTotalData>  $categories
     * @param  list<PropertyCostTrendPointData>  $trend
     * @param  list<PropertyCostUnitTotalData>  $units
     */
    public function __construct(
        public string $month,
        public string $total,
        public string $previousTotal,
        public string $recurring,
        public string $oneOff,
        public array $categories,
        public array $trend,
        public array $units,
    ) {}
}
