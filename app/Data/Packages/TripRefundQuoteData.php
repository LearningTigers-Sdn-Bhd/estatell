<?php

namespace App\Data\Packages;

use Spatie\LaravelData\Data;

/**
 * The answer of the trip refund quote route: the part of each share and the total. A refused quote has no shares and an
 * `error` message.
 */
class TripRefundQuoteData extends Data
{
    /**
     * @param  list<TripRefundShareData>  $shares
     */
    public function __construct(
        public array $shares,
        public ?string $total,
        public ?string $error,
    ) {}
}
