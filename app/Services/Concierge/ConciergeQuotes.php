<?php

namespace App\Services\Concierge;

use App\Data\Kiosk\KioskWalkInData;
use App\Data\Kiosk\KioskWalkInRoomData;
use App\Models\ConciergeQuote;
use App\Models\Property;
use App\Services\Kiosk\KioskWalkIn;
use App\Services\Kiosk\KioskWalkInOffer;
use Brick\Money\Money;

/**
 * Reads AI quote links: the search a quote prices and books with, and the open link of an AI chat. The AI module
 * passes the chat's turn ids, as a quote knows only its turn. See docs/35-ai-assistant/03-places-and-routes.md#quote-links.
 */
class ConciergeQuotes
{
    public function __construct(private KioskWalkIn $walkIn) {}

    /**
     * What the quote costs now: every room priced again on its plan as the booking will charge it, summed. Null when the
     * link is used or expired, or any of its rooms can no longer be booked on that plan.
     */
    public function priceNow(Property $property, ConciergeQuote $quote): ?Money
    {
        if ($quote->reservation_id !== null || ! $quote->expires_at->isFuture()) {
            return null;
        }
        $search = $this->search($quote);
        $total = null;

        foreach ($this->rooms($quote) as $room) {
            $offer = array_find($this->walkIn->quotable($property, $search->forRoom($room), $room->roomTypeId, $quote->rate_plan_id), fn (KioskWalkInOffer $offer): bool => $offer->available);

            if ($offer === null) {
                return null;
            }
            $total = $total === null ? $offer->total : $total->plus($offer->total);
        }

        return $total;
    }

    /**
     * The stay a quote is for: its dates and its first room's adults and children's ages.
     */
    public function search(ConciergeQuote $quote): KioskWalkInData
    {
        $quote->loadMissing('rooms.children');
        $room = $quote->rooms->firstOrFail();

        return new KioskWalkInData(
            $quote->arrival_date,
            (int) $quote->arrival_date->diffInDays($quote->departure_date),
            $room->adults,
            array_values($room->children->map(fn ($child): int => $child->age)->all()),
        );
    }

    /**
     * Every room of a quote, in order, with its room type and party, as the booking takes them.
     *
     * @return non-empty-list<KioskWalkInRoomData>
     */
    public function rooms(ConciergeQuote $quote): array
    {
        $quote->loadMissing('rooms.children');
        $rooms = array_values($quote->rooms->map(fn ($room): KioskWalkInRoomData => new KioskWalkInRoomData(
            $room->room_type_id,
            $room->adults,
            array_values($room->children->map(fn ($child): int => $child->age)->all()),
        ))->all());

        return $rooms !== [] ? $rooms : throw new \LogicException('A quote has at least one room.');
    }

    /**
     * The newest link of the chat that is not booked and not expired, or null.
     *
     * @param  list<int>  $aiTurnIds
     */
    public function openInChat(int $propertyId, array $aiTurnIds): ?ConciergeQuote
    {
        if ($aiTurnIds === []) {
            return null;
        }

        return ConciergeQuote::query()
            ->where('property_id', $propertyId)
            ->whereIn('ai_turn_id', $aiTurnIds)
            ->whereNull('reservation_id')
            ->where('expires_at', '>', now())
            ->with(['rooms.roomType', 'ratePlan'])
            ->latest('id')
            ->first();
    }
}
