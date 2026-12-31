<?php

namespace App\Services\CityLedger;

/**
 * One line under "This payment covers" on the receipt of a payment for an agent trip: the part of an invoice that went to
 * one property, or the credit left (no invoice).
 */
final readonly class ArReceiptLine
{
    public function __construct(
        public ?string $invoiceNumber,
        public string $propertyName,
        public string $amount,
    ) {}
}
