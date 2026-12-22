<?php

namespace App\Http\Resources\Booking\V1;

use App\Services\BookingEngine\BookingBasketPrice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The price of the rooms a guest chose, with one offer for each line. Only for a price with no refusal.
 *
 * @property BookingBasketPrice $resource
 */
class BookingPricingResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $price = $this->resource;

        return [
            'currency' => $price->onlineTotal?->getCurrency()->getCurrencyCode(),
            'online_total' => (string) $price->onlineTotal?->getAmount(),
            'pay_at_property' => (string) $price->deskTotal?->getAmount(),
            'lines' => BookingOfferResource::collection($price->offers ?? [])->resolve($request),
        ];
    }
}
