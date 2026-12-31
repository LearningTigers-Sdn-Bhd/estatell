<?php

namespace App\Services\Payments;

/**
 * One stay's line on the receipt of a whole trip payment. `amount` is what the share paid on that stay's bill, without
 * any surcharge.
 */
final readonly class ReceiptShare
{
    public function __construct(
        public string $propertyName,
        public string $reservationReference,
        public string $stay,
        public string $amount,
    ) {}
}
