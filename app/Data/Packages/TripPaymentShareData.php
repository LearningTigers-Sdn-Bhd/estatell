<?php

namespace App\Data\Packages;

use Spatie\LaravelData\Data;

/**
 * One stay in the preview of a trip payment: what it owes now and the part of the payment it takes (decimal strings).
 */
class TripPaymentShareData extends Data
{
    public function __construct(
        public string $propertyName,
        public string $reference,
        public string $owes,
        public string $amount,
    ) {}
}
