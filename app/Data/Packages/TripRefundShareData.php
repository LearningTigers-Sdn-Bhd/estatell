<?php

namespace App\Data\Packages;

use Spatie\LaravelData\Data;

/**
 * One share of a whole trip payment in the refund and void forms: what is left of it to give back, and its amount: its
 * part of the refund being planned, or all it took for the payment itself (decimal strings).
 */
class TripRefundShareData extends Data
{
    public function __construct(
        public string $propertyName,
        public string $reference,
        public string $left,
        public string $amount,
    ) {}
}
