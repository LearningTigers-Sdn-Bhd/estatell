<?php

namespace App\Data\Packages;

use App\Enums\TripPaymentScope;
use Spatie\LaravelData\Data;

/**
 * The whole trip payment behind a payment row: what it took, what is left to give back, each share, and whether a refund
 * starts on the whole payment or on this stay only.
 * See docs/09-packages/04-cross-property-packages.md#refund-or-void-a-trip-payment.
 */
class TripRefundData extends Data
{
    /**
     * @param  list<TripRefundShareData>  $shares
     */
    public function __construct(
        public string $amount,
        public string $left,
        public TripPaymentScope $startsOn,
        public array $shares,
    ) {}
}
