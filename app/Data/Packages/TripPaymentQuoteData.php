<?php

namespace App\Data\Packages;

use Spatie\LaravelData\Data;

/**
 * The answer of the trip payment quote route: the share of each live stay, then the same amounts as `PaymentQuoteData`
 * for the whole payment. `extra` is the part above everything owed, which stays as credit at `extraPropertyName`. A
 * refused quote has no shares and no amounts, and an `error` message.
 * See docs/09-packages/04-cross-property-packages.md#pay-the-trip.
 */
class TripPaymentQuoteData extends Data
{
    /**
     * @param  list<TripPaymentShareData>  $shares
     */
    public function __construct(
        public array $shares,
        public ?string $amount,
        public ?string $surcharge,
        public ?string $surchargeTax,
        public ?string $total,
        public ?string $extra,
        public ?string $extraPropertyName,
        public ?string $error,
    ) {}

    public static function refused(string $error): self
    {
        return new self([], null, null, null, null, null, null, $error);
    }
}
