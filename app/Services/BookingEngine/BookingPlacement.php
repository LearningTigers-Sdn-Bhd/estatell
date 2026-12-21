<?php

namespace App\Services\BookingEngine;

use App\Actions\BookingEngine\BookingHoldResult;
use App\Data\BookingEngine\ChosenRoomData;
use App\Data\BookingEngine\NewBookingHoldLineData;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\RoomType;
use App\Services\Property\GuestAges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Places a whole party in the rooms a guest chose so far, prices them, and prices every room the guest could add. It reads
 * only. Rooms that cannot be booked yet, such as fewer than a rate needs, are answered and not refused, so the guest can go
 * on choosing. See docs/29-booking-engine/02-api.md#party-placement.
 */
class BookingPlacement
{
    public function __construct(
        private BookingOffers $offers,
        private BookingBasket $basket,
        private PartyPlacement $placement,
        private GuestAges $guestAges,
        private BookingHoldLimits $limits,
    ) {}

    /**
     * @param  list<int>  $childAges
     * @param  list<ChosenRoomData>  $rooms
     */
    public function place(Property $property, CarbonImmutable $arrival, CarbonImmutable $departure, int $adults, array $childAges, array $rooms, string $nationality): BookingPlacementResult
    {
        if (array_sum(array_map(fn (ChosenRoomData $room): int => $room->quantity, $rooms)) > $adults) {
            return BookingPlacementResult::refused(BookingPlacementResult::REFUSAL_TOO_MANY_ROOMS, trans_choice('Each room needs an adult, so you can choose at most :count room.|Each room needs an adult, so you can choose at most :count rooms.', $adults));
        }

        $plans = $this->offers->plansOnSale($property);
        $chosen = [];
        $chosenTypes = [];

        foreach ($rooms as $room) {
            $roomType = $plans->find($room->ratePlanId)?->roomTypes->find($room->roomTypeId);

            if ($roomType === null) {
                return BookingPlacementResult::refused(BookingHoldResult::REFUSAL_PLAN_NOT_AVAILABLE, __('This rate cannot be booked online.'));
            }

            array_push($chosen, ...array_fill(0, $room->quantity, $room));
            array_push($chosenTypes, ...array_fill(0, $room->quantity, $roomType));
        }

        $split = $this->guestAges->split($property, $adults, $childAges);
        $party = $this->placement->place($chosenTypes, $adults, $split['countedAsAdults'], $split['childAges']);

        $lines = array_map(fn (ChosenRoomData $room, array $guests): NewBookingHoldLineData => new NewBookingHoldLineData(
            $room->roomTypeId,
            $room->ratePlanId,
            $guests['adults'],
            $guests['childAges'],
        ), $chosen, $party->rooms);

        // With no one left to place, or no adult for another room, an offer shows what the room takes on its own.
        $before = $party->isComplete() || count($chosenTypes) >= $adults ? [] : $chosenTypes;

        return BookingPlacementResult::placed(
            $lines,
            $party,
            $lines === [] ? null : $this->basket->price($property, $arrival, $departure, $lines, $nationality),
            $this->offersForNextRoom($property, $arrival, $departure, $plans, fn (RoomType $roomType): array => $this->placement->place([...$before, $roomType], $adults, $split['countedAsAdults'], $split['childAges'])->rooms[count($before)], $nationality),
            min($adults, $this->limits->linesLeft($property)),
        );
    }

    /**
     * Every room type of every plan on sale, priced for the guests that one more such room takes.
     *
     * @param  Collection<int, RatePlan>  $plans
     * @param  callable(RoomType): array{adults: int, childAges: list<int>}  $guestsIn
     * @return list<array{guests: NewBookingHoldLineData, offer: BookingOffer}>
     */
    private function offersForNextRoom(Property $property, CarbonImmutable $arrival, CarbonImmutable $departure, Collection $plans, callable $guestsIn, string $nationality): array
    {
        $lines = [];

        foreach ($plans as $plan) {
            foreach ($plan->roomTypes as $roomType) {
                $guests = $guestsIn($roomType);
                $lines[] = new NewBookingHoldLineData($roomType->id, $plan->id, $guests['adults'], $guests['childAges']);
            }
        }

        $offers = [];

        foreach ($this->offers->forLines($property, $arrival, $departure, $lines, $nationality) as $index => $offer) {
            if ($offer !== null) {
                $offers[] = ['guests' => $lines[$index], 'offer' => $offer];
            }
        }

        return $offers;
    }
}
