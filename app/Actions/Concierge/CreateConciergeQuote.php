<?php

namespace App\Actions\Concierge;

use App\Data\Kiosk\KioskWalkInData;
use App\Data\Kiosk\KioskWalkInRoomData;
use App\Models\ConciergeQuote;
use App\Models\Property;
use App\Services\Availability\AvailabilityService;
use App\Services\BookingEngine\BookingWindow;
use App\Services\Concierge\ConciergeRoomSets;
use App\Services\Kiosk\KioskWalkIn;
use App\Services\Kiosk\KioskWalkInOffer;
use App\Services\Rates\PricingBasisLock;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Save a quote link for one plan and one or more rooms of a future stay. Nothing is booked or held: the guest books on
 * the quote page. Each room's price is the one the booking will charge (`KioskWalkIn::quotable`), the quote's total is
 * their sum, and the link lasts `VALID_HOURS`. Refused, writing nothing, when the dates are wrong, the arrival is outside
 * `BookingWindow`, a room is not free on that plan, or a room set passes the hotel's room limit or the plan's Rooms per
 * booking. See docs/35-ai-assistant/03-places-and-routes.md#quote-links and #room-sets.
 */
class CreateConciergeQuote
{
    public const int VALID_HOURS = 24;

    public function __construct(
        private KioskWalkIn $walkIn,
        private BookingWindow $window,
        private ConciergeRoomSets $roomSets,
        private AvailabilityService $availability,
        private PricingBasisLock $pricingBasisLock,
    ) {}

    /**
     * @param  non-empty-list<KioskWalkInRoomData>  $rooms
     */
    public function __invoke(Property $property, int $ratePlanId, CarbonImmutable $arrival, CarbonImmutable $departure, array $rooms): ConciergeQuoteCreated
    {
        $arrival = $arrival->startOfDay();
        $departure = $departure->startOfDay();

        if (! $departure->isAfter($arrival) || array_any($rooms, fn (KioskWalkInRoomData $room): bool => $room->adults < 1)) {
            return ConciergeQuoteCreated::refused('invalid_dates');
        }

        $property->loadMissing('settings');

        if (! $this->window->contains($property, $arrival)) {
            return ConciergeQuoteCreated::refused('outside_window');
        }

        $isSet = count($rooms) > 1;

        if ($isSet && count($rooms) > $property->settings->ai_max_quote_rooms) {
            return ConciergeQuoteCreated::refused('too_many_rooms');
        }

        $search = new KioskWalkInData($arrival, (int) $arrival->diffInDays($departure), $rooms[0]->adults, $rooms[0]->childAges);
        $offers = [];

        foreach ($rooms as $room) {
            $offer = array_find($this->walkIn->quotable($property, $search->forRoom($room), $room->roomTypeId, $ratePlanId), fn (KioskWalkInOffer $offer): bool => $offer->available);

            if ($offer === null) {
                return ConciergeQuoteCreated::refused('no_room_available');
            }
            $offers[] = $offer;
        }

        if ($isSet && ! $this->roomSets->allowsRooms($offers[0]->ratePlan, count($rooms))) {
            return ConciergeQuoteCreated::refused('too_many_rooms');
        }

        foreach (array_count_values(array_map(fn (KioskWalkInOffer $offer): int => $offer->roomType->id, $offers)) as $typeId => $used) {
            $type = array_find($offers, fn (KioskWalkInOffer $offer): bool => $offer->roomType->id === $typeId)->roomType;

            if ($used > 1 && $this->availability->availableForStay($type, $arrival, $departure) < $used) {
                return ConciergeQuoteCreated::refused('no_room_available');
            }
        }

        $total = array_reduce($offers, fn (?Money $sum, KioskWalkInOffer $offer): Money => $sum === null ? $offer->total : $sum->plus($offer->total));

        $quote = DB::transaction(function () use ($property, $offers, $rooms, $arrival, $departure, $total): ?ConciergeQuote {
            $quote = ConciergeQuote::query()->create([
                'property_id' => $property->id,
                'token' => Str::random(40),
                'rate_plan_id' => $offers[0]->ratePlan->id,
                'arrival_date' => $arrival,
                'departure_date' => $departure,
                'quoted_total' => (string) $total->getAmount(),
                'expires_at' => now()->addHours(self::VALID_HOURS),
            ]);

            if ($this->pricingBasisLock->changedSince($offers[0]->ratePlan)) {
                $quote->delete();

                return null;
            }

            foreach ($rooms as $index => $room) {
                $saved = $quote->rooms()->create([
                    'position' => $index + 1,
                    'room_type_id' => $room->roomTypeId,
                    'adults' => $room->adults,
                    'line_total' => (string) $offers[$index]->total->getAmount(),
                ]);
                $saved->children()->createMany(array_map(fn (int $age): array => ['age' => $age], $room->childAges));
            }

            return $quote;
        });

        return $quote === null ? ConciergeQuoteCreated::refused('no_room_available') : ConciergeQuoteCreated::created($quote);
    }
}
