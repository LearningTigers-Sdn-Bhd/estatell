<?php

namespace App\Data\OwnerStatements;

use App\Enums\OwnerRevenueBase;
use Spatie\LaravelData\Data;

class StatementSettingsData extends Data
{
    /**
     * @param  list<OtaCommissionRowData>  $otaSources
     */
    public function __construct(
        public OwnerRevenueBase $revenueBase,
        public string $defaultSharePercent,
        public array $otaSources,
        public StatementExampleData $example,
    ) {}
}
