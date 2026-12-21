<?php

namespace App\Services\BookingEngine;

use App\Data\BookingEngine\NewBookingHoldLineData;

/**
 * What `BookingPlacement` works out, or a stable refusal code with a message that is safe to show. `price` is null with no
 * rooms, and holds its own refusal when the chosen rooms cannot be booked as they are.
 */
class BookingPlacementResult
{
    public const string REFUSAL_TOO_MANY_ROOMS = 'too_many_rooms';

    /**
     * @param  list<NewBookingHoldLineData>  $lines
     * @param  list<int>  $unplacedChildAges
     * @param  list<array{guests: NewBookingHoldLineData, offer: BookingOffer}>  $offers
     */
    private function __construct(
        public readonly array $lines,
        public readonly int $unplacedAdults,
        public readonly array $unplacedChildAges,
        public readonly ?BookingBasketPrice $price,
        public readonly array $offers,
        public readonly ?string $refusal,
        public readonly ?string $message,
    ) {}

    /**
     * @param  list<NewBookingHoldLineData>  $lines
     * @param  list<array{guests: NewBookingHoldLineData, offer: BookingOffer}>  $offers
     */
    public static function placed(array $lines, PlacedParty $party, ?BookingBasketPrice $price, array $offers): self
    {
        return new self($lines, $party->unplacedAdults, $party->unplacedChildAges, $price, $offers, null, null);
    }

    public static function refused(string $refusal, string $message): self
    {
        return new self([], 0, [], null, [], $refusal, $message);
    }
}
