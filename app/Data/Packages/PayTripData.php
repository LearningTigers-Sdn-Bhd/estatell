<?php

namespace App\Data\Packages;

use Spatie\LaravelData\Data;

/**
 * Pay the trip: one amount on one payment method of this lodge, with its reference, the day the money came in and the form's idempotency UUID.
 * See docs/09-packages/04-cross-property-packages.md#pay-the-trip.
 */
class PayTripData extends Data
{
    public function __construct(
        public int $paymentMethodId,
        public string $amount,
        public ?string $reference,
        public string $idempotencyKey,
        public ?string $notes = null,
        public ?string $receivedOn = null,
    ) {}
}
