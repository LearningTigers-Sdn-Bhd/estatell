<?php

namespace App\Data\Concierge;

use App\Models\ConciergeQuote;
use App\Models\ConciergeQuoteRoom;
use App\Services\Concierge\ConciergeRoomSet;
use Brick\Money\Money;
use Spatie\LaravelData\Data;

/**
 * A quote link as its page shows it. `roomTypeName` names the room, or the room set ("2× Deluxe Double"), and `rooms`
 * lists each room with who sleeps in it. `adults` and `childAges` are the whole party. `total` is the price of every
 * room now, null when any room can no longer be booked on that plan; `quotedTotal` is the price the guest was told.
 * See docs/35-ai-assistant/03-places-and-routes.md#quote-links and #room-sets.
 */
class ConciergeQuoteData extends Data
{
    public function __construct(
        public string $token,
        public string $roomTypeName,
        public string $ratePlanName,
        public string $arrivalDate,
        public string $departureDate,
        public int $nights,
        public int $adults,
        /** @var list<int> */
        public array $childAges,
        /** @var list<ConciergeQuoteRoomData> */
        public array $rooms,
        public string $quotedTotal,
        public ?string $total,
        public string $currency,
        public bool $expired,
    ) {}

    public static function fromQuote(ConciergeQuote $quote, ?Money $total, string $currency): self
    {
        $rooms = $quote->rooms->sortBy('position')->values();

        return new self(
            $quote->token,
            ConciergeRoomSet::labelFor(array_values($rooms->map(fn (ConciergeQuoteRoom $room): string => $room->roomType->name)->all())),
            $quote->ratePlan->name,
            $quote->arrival_date->toDateString(),
            $quote->departure_date->toDateString(),
            (int) $quote->arrival_date->diffInDays($quote->departure_date),
            (int) $rooms->sum('adults'),
            array_values($rooms->flatMap(fn (ConciergeQuoteRoom $room) => $room->children->map(fn ($child): int => $child->age))->all()),
            array_values($rooms->map(fn (ConciergeQuoteRoom $room): ConciergeQuoteRoomData => ConciergeQuoteRoomData::fromRoom($room))->all()),
            (string) $quote->quoted_total,
            $total === null ? null : (string) $total->getAmount(),
            $currency,
            ! $quote->expires_at->isFuture(),
        );
    }
}
