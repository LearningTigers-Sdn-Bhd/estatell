<?php

namespace App\Data\Commissions;

use App\Enums\PropertyProduct;
use Spatie\LaravelData\Data;

/**
 * The Channel Manager only price of one property, for its admin Commissions tab: the price in force today, whether it is
 * the property's own, this month's fee at today's room count, and the property's own prices.
 *
 * @see docs/30-commission-fees/07-channel-manager-only-price.md
 */
class ChannelManagerOnlySummaryData extends Data
{
    /**
     * @param  list<ChannelManagerPriceData>  $ownPrices
     */
    public function __construct(
        public PropertyProduct $product,
        public ?ChannelManagerPriceData $current,
        public bool $isOwn,
        public int $rooms,
        public int $extraRooms,
        public ?string $monthlyFee,
        public string $currency,
        public array $ownPrices,
    ) {}
}
