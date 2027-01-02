<?php

namespace App\Data\ExtraBeds;

use App\Models\ExtraBed;
use App\Models\Tax;
use Spatie\LaravelData\Data;

/**
 * One type of extra bed on Products › Extra beds. Expects `chargeItem.transactionCode.applicableTaxes` to be loaded.
 */
class ExtraBedData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public int $quantity,
        /** The price per night before tax. Null is free. */
        public ?string $amount,
        /** @var list<int> */
        public array $taxIds,
        /** @var list<string> */
        public array $taxNames,
        public bool $active,
        /** How many are in rooms tonight. */
        public int $assignedTonight,
    ) {}

    public static function fromModel(ExtraBed $extraBed, int $assignedTonight): self
    {
        $taxes = $extraBed->chargeItem->transactionCode->applicableTaxes;

        return new self(
            id: $extraBed->id,
            name: $extraBed->name,
            quantity: $extraBed->quantity,
            amount: $extraBed->chargeItem->default_amount,
            taxIds: array_values($taxes->map(fn (Tax $tax): int => $tax->id)->all()),
            taxNames: array_values($taxes->map(fn (Tax $tax): string => $tax->name)->all()),
            active: $extraBed->active,
            assignedTonight: $assignedTonight,
        );
    }
}
