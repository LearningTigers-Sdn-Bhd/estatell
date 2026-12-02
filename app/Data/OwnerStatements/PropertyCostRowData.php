<?php

namespace App\Data\OwnerStatements;

use App\Enums\CostAllocation;
use App\Enums\CostRecurrence;
use App\Enums\CostScope;
use App\Enums\PropertyCostCategory;
use App\Models\PropertyCost;
use App\Models\Room;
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

    public static function fromModel(PropertyCost $cost): self
    {
        return new self(
            id: $cost->id,
            name: $cost->name,
            category: $cost->category,
            amount: $cost->amount,
            recurrence: $cost->recurrence,
            startsOn: $cost->starts_on->toDateString(),
            endsOn: $cost->ends_on?->toDateString(),
            scope: $cost->scope,
            roomIds: array_values($cost->rooms->map(fn (Room $room): int => $room->id)->all()),
            roomNumbers: array_values($cost->rooms->map(fn (Room $room): string => $room->number)->all()),
            allocation: $cost->allocation,
            notes: $cost->notes,
            archived: $cost->archived_at !== null,
        );
    }
}
