<?php

namespace App\Http\Resources\Booking\V1;

use App\Data\BookingEngine\NewBookingHoldLineData;
use App\Services\BookingEngine\BookingOffer;
use App\Services\BookingEngine\BookingPlacementResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Who sleeps where, who has no room yet, the price so far and what one more room costs. `blocked` says why the chosen rooms
 * cannot be booked as they are; `pricing` is then null.
 *
 * @property BookingPlacementResult $resource
 */
class BookingPlacementResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $placement = $this->resource;
        $price = $placement->price;

        return [
            'lines' => array_map(fn (NewBookingHoldLineData $line): array => [
                'room_type_id' => $line->roomTypeId,
                'rate_plan_id' => $line->ratePlanId,
                ...$this->guests($line),
            ], $placement->lines),
            'unplaced' => ['adults' => $placement->unplacedAdults, 'child_ages' => $placement->unplacedChildAges],
            'pricing' => $price === null || $price->refusal !== null ? null : (new BookingPricingResource($price))->resolve($request),
            'blocked' => $price?->refusal === null ? null : ['code' => $price->refusal, 'message' => $price->message],
            'offers' => array_map(
                /** @param array{guests: NewBookingHoldLineData, offer: BookingOffer} $next */
                fn (array $next): array => ['guests' => $this->guests($next['guests']), ...(new BookingOfferResource($next['offer']))->resolve($request)],
                $placement->offers,
            ),
            'rooms_allowed' => $placement->roomsAllowed,
        ];
    }

    /**
     * @return array{adults: int, child_ages: list<int>}
     */
    private function guests(NewBookingHoldLineData $line): array
    {
        return ['adults' => $line->adults, 'child_ages' => $line->childAges];
    }
}
