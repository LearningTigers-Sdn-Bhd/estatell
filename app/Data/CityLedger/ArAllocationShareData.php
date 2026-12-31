<?php

namespace App\Data\CityLedger;

use App\Models\ArAllocationShare;
use Spatie\LaravelData\Data;

/**
 * The part of one property in a payment matched to the invoice of an agent trip.
 */
class ArAllocationShareData extends Data
{
    public function __construct(
        public int $propertyId,
        public string $propertyName,
        public string $amount,
    ) {}

    /**
     * Expects `property` to be loaded.
     */
    public static function fromModel(ArAllocationShare $share): self
    {
        return new self(
            propertyId: $share->property_id,
            propertyName: $share->property->name,
            amount: $share->amount,
        );
    }
}
