<?php

namespace App\Data\OwnerStatements;

use App\Enums\CostAllocation;
use App\Enums\CostRecurrence;
use App\Enums\CostScope;
use App\Enums\PropertyCostCategory;
use Spatie\LaravelData\Data;

class PropertyCostRowData extends Data
{
    /**
     * @param  list<int>  $roomIds
     * @param  list<string>  $roomNumbers
     */
    public function __construct(
        public int $id,
        public string $name,
        public PropertyCostCategory $category,
        public string $amount,
        public CostRecurrence $recurrence,
        public string $startsOn,
        public ?string $endsOn,
        public CostScope $scope,
        public array $roomIds,
        public array $roomNumbers,
        public CostAllocation $allocation,
        public ?string $notes,
        public bool $archived,
    ) {}
}
