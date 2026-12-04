<?php

namespace App\Services\OwnerStatements;

use App\Enums\PropertyCostCategory;
use App\Models\Room;
use Carbon\CarbonImmutable;

final readonly class OwnerStatementLineFigures
{
    /**
     * @param  list<array{name: string, category: PropertyCostCategory, amount: string}>  $costs
     * @param  list<array{arrival: string, departure: string, guests: int, amount: string}>  $bookings  Read only when a statement is issued.
     */
    public function __construct(
        public Room $room,
        public CarbonImmutable $ownedFrom,
        public CarbonImmutable $ownedTo,
        public int $nights,
        public string $revenue,
        public array $costs,
        public string $costsTotal,
        public string $net,
        public string $sharePercent,
        public string $ownerAmount,
        public int $ownershipId,
        public array $bookings = [],
    ) {}
}
