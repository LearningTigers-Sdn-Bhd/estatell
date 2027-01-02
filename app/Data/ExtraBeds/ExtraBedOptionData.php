<?php

namespace App\Data\ExtraBeds;

use App\Models\ExtraBed;
use Spatie\LaravelData\Data;

/**
 * A type staff can assign, with how many are free on each night of the reservation. Expects `chargeItem` to be loaded.
 */
class ExtraBedOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $amount,
        /** @var array<string, int> Free beds by night (`Y-m-d`). */
        public array $free,
    ) {}

    /**
     * @param  array<string, int>  $assigned  The number assigned by night.
     */
    public static function fromModel(ExtraBed $extraBed, array $assigned): self
    {
        return new self(
            id: $extraBed->id,
            name: $extraBed->name,
            amount: $extraBed->chargeItem->default_amount,
            free: array_map(fn (int $count): int => max(0, $extraBed->quantity - $count), $assigned),
        );
    }
}
