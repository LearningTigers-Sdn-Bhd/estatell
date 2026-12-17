<?php

namespace App\Data\Packages;

use App\Data\Reservations\RatePlanOptionData;
use App\Data\Reservations\RoomTypeOptionData;
use Spatie\LaravelData\Data;

/**
 * A lodge a trip row can book on the New trip page: this lodge first, then each lodge of the group where the user has
 * `reservations.manage`. Its active room types and the rate plans a paid stay may use (active, nightly, not
 * complimentary). `code` builds the URLs of that lodge's quote and availability.
 * See docs/09-packages/04-cross-property-packages.md#booking.
 */
class TripLodgeOptionData extends Data
{
    /**
     * @param  list<RoomTypeOptionData>  $roomTypes
     * @param  list<RatePlanOptionData>  $ratePlans
     */
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public bool $isThis,
        public array $roomTypes,
        public array $ratePlans,
    ) {}
}
