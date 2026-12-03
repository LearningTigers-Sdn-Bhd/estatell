<?php

namespace App\Data\OwnerStatements;

use App\Enums\PropertyCostCategory;
use Spatie\LaravelData\Data;

/** @phpstan-import-type SnapshotLine from OwnerStatementData */
class OwnerStatementOwnerLineData extends Data
{
    /**
     * @param  list<array{name: string, category: PropertyCostCategory, amount: string}>  $costs
     */
    public function __construct(
        public string $roomNumber,
        public string $roomTypeName,
        public string $ownedFrom,
        public string $ownedTo,
        public int $nights,
        public string $revenue,
        public array $costs,
        public string $costsTotal,
        public string $net,
        public string $sharePercent,
        public string $ownerAmount,
    ) {}

    /** @param SnapshotLine $line */
    public static function fromSnapshot(array $line): self
    {
        return new self(
            roomNumber: $line['room_number'],
            roomTypeName: $line['room_type'],
            ownedFrom: $line['owned_from'],
            ownedTo: $line['owned_to'],
            nights: $line['nights'],
            revenue: $line['revenue'],
            costs: array_map(
                fn (array $cost): array => [
                    'name' => $cost['name'],
                    'category' => PropertyCostCategory::from($cost['category']),
                    'amount' => $cost['amount'],
                ],
                $line['costs'],
            ),
            costsTotal: $line['costs_total'],
            net: $line['net'],
            sharePercent: $line['share_percent'],
            ownerAmount: $line['owner_amount'],
        );
    }
}
