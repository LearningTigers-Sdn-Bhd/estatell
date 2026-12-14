<?php

namespace App\Services\Concierge;

use App\Data\Kiosk\KioskWalkInData;
use App\Enums\SellUnit;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\RoomType;
use App\Services\Availability\AvailabilityService;
use App\Services\Kiosk\KioskWalkIn;
use App\Services\Kiosk\KioskWalkInOffer;

/**
 * Splits a party no single room fits into room sets: the fewest rooms that hold everyone, every room on the same plan,
 * each room priced for its own guests as the booking will price it. Only private rooms take part; a shared dorm sells
 * one bed to one adult. See docs/35-ai-assistant/03-places-and-routes.md#room-sets.
 */
class ConciergeRoomSets
{
    public const int MAX_SETS = 3;

    public const int MAX_LINES = 6;

    public const int PLANS_PER_SET_WHEN_CUT = 2;

    public function __construct(private KioskWalkIn $walkIn, private AvailabilityService $availability) {}

    /**
     * The room sets for a night search whose party `GuestAges` has already split by the property's age groups. None
     * when one room fits the party, or when no rooms are free for it.
     */
    public function forParty(Property $property, KioskWalkInData $search): ConciergeRoomSetList
    {
        if ($search->isDayUse()) {
            return ConciergeRoomSetList::none();
        }
        $free = $this->freeTypes($property, $search);
        $children = count($search->childAges);

        foreach ($free as $type) {
            if ($type['type']->max_adults >= $search->adults && $type['type']->max_children >= $children) {
                return ConciergeRoomSetList::none();
            }
        }
        $roomCount = $this->fewestRooms($free, $search->adults, $children);

        if ($roomCount === null) {
            return ConciergeRoomSetList::none();
        }
        if ($roomCount > $property->settings->ai_max_quote_rooms) {
            return ConciergeRoomSetList::overLimit();
        }
        $sets = [];
        $priced = [];
        $tooManyForPlan = false;

        foreach ($this->combinations($free, $roomCount) as $types) {
            $rooms = $this->place($types, $search);

            if ($rooms === null) {
                continue;
            }
            $plans = $this->plans($property, $search, $rooms, $priced, $tooManyForPlan);

            if ($plans !== []) {
                $sets[] = new ConciergeRoomSet($rooms, $plans);
            }
        }
        if ($sets === []) {
            return $tooManyForPlan ? ConciergeRoomSetList::overLimit() : ConciergeRoomSetList::none();
        }

        return new ConciergeRoomSetList($this->shortList($sets));
    }

    /**
     * The private room types with a plan sold online and a free unit for the whole stay, biggest first.
     *
     * @return list<array{type: RoomType, units: int}>
     */
    private function freeTypes(Property $property, KioskWalkInData $search): array
    {
        $departure = $search->arrival->addDays($search->nights);
        $types = RoomType::query()->where('property_id', $property->id)->active()->where('sell_unit', SellUnit::Room)
            ->whereHas('ratePlans', fn ($plans) => $plans->where('rate_plans.property_id', $property->id)->bookableOnline())
            ->ordered()->get()
            ->sortBy([['max_adults', 'desc'], ['max_children', 'desc']])->values();
        $free = [];

        foreach ($types as $type) {
            $units = $this->availability->availableForStay($type, $search->arrival, $departure);

            if ($units > 0) {
                $free[] = ['type' => $type, 'units' => $units];
            }
        }

        return $free;
    }

    /**
     * The number of rooms a greedy fill needs, taking the biggest free rooms first, or null when the free rooms cannot
     * hold the party with at least one adult in every room.
     *
     * @param  list<array{type: RoomType, units: int}>  $free
     */
    private function fewestRooms(array $free, int $adults, int $children): ?int
    {
        $rooms = 0;
        $adultBeds = 0;
        $childBeds = 0;

        foreach ($free as $type) {
            for ($unit = 0; $unit < $type['units']; $unit++) {
                $rooms++;
                $adultBeds += $type['type']->max_adults;
                $childBeds += $type['type']->max_children;

                if ($adultBeds >= $adults && $childBeds >= $children) {
                    return $rooms <= $adults ? $rooms : null;
                }
            }
        }

        return null;
    }

    /**
     * Every choice of `$count` rooms from the free types, a type used at most as often as it has free units.
     *
     * @param  list<array{type: RoomType, units: int}>  $free
     * @return iterable<list<RoomType>>
     */
    private function combinations(array $free, int $count, int $from = 0): iterable
    {
        if ($count === 0) {
            yield [];

            return;
        }
        for ($index = $from; $index < count($free); $index++) {
            for ($used = min($count, $free[$index]['units']); $used >= 1; $used--) {
                foreach ($this->combinations($free, $count - $used, $index + 1) as $rest) {
                    yield [...array_fill(0, $used, $free[$index]['type']), ...$rest];
                }
            }
        }
    }

    /**
     * Who sleeps where: one adult in every room, then the other adults and the children filling the rooms in order,
     * each within its limits. Null when the party does not fit these rooms.
     *
     * @param  list<RoomType>  $types
     * @return non-empty-list<ConciergeRoomSetRoom>|null
     */
    private function place(array $types, KioskWalkInData $search): ?array
    {
        if ($types === []) {
            return null;
        }
        $adults = array_fill(0, count($types), 1);
        $children = array_fill(0, count($types), []);
        $adultsLeft = $search->adults - count($types);
        $childAges = $search->childAges;

        foreach ($types as $index => $type) {
            $extra = min($adultsLeft, $type->max_adults - 1);
            $adults[$index] += $extra;
            $adultsLeft -= $extra;
            $children[$index] = array_splice($childAges, 0, $type->max_children);
        }
        if ($adultsLeft !== 0 || $childAges !== []) {
            return null;
        }

        return array_map(fn (RoomType $type, int $index): ConciergeRoomSetRoom => new ConciergeRoomSetRoom($type, $adults[$index], $children[$index]), $types, array_keys($types));
    }

    /**
     * The plans every room of the set sells online and whose Rooms per booking allows the set, cheapest first. Prices
     * are kept in `$priced` by room type and guests, so a room is priced once for all the sets.
     *
     * @param  list<ConciergeRoomSetRoom>  $rooms
     * @param  array<string, array<int, KioskWalkInOffer>>  $priced
     * @return list<ConciergeRoomSetPlan>
     */
    private function plans(Property $property, KioskWalkInData $search, array $rooms, array &$priced, bool &$tooManyForPlan): array
    {
        $totals = null;
        $plans = [];

        foreach ($rooms as $room) {
            $key = $room->roomType->id.'|'.$room->adults.'|'.implode(',', $room->childAges);
            $priced[$key] ??= array_column(array_map(
                fn (KioskWalkInOffer $offer): array => ['plan' => $offer->ratePlan->id, 'offer' => $offer],
                array_filter($this->walkIn->quotable($property, $search->forRoom($room->toWalkInRoom()), $room->roomType->id), fn (KioskWalkInOffer $offer): bool => $offer->available),
            ), 'offer', 'plan');
            $offers = $priced[$key];
            $next = [];

            foreach ($offers as $planId => $offer) {
                if ($totals === null || isset($totals[$planId])) {
                    $next[$planId] = $totals === null ? $offer->total : $totals[$planId]->plus($offer->total);
                    $plans[$planId] = $offer->ratePlan;
                }
            }
            $totals = $next;
        }
        $result = [];

        foreach ($totals ?? [] as $planId => $total) {
            if (! $this->allowsRooms($plans[$planId], count($rooms))) {
                $tooManyForPlan = $tooManyForPlan || ($plans[$planId]->max_rooms !== null && count($rooms) > $plans[$planId]->max_rooms);

                continue;
            }
            $result[] = new ConciergeRoomSetPlan($plans[$planId], $total);
        }
        usort($result, fn (ConciergeRoomSetPlan $a, ConciergeRoomSetPlan $b): int => $a->total->compareTo($b->total));

        return $result;
    }

    /**
     * Whether the plan's Rooms per booking allows a booking of `$rooms` rooms.
     */
    public function allowsRooms(RatePlan $plan, int $rooms): bool
    {
        return ($plan->min_rooms === null || $rooms >= $plan->min_rooms) && ($plan->max_rooms === null || $rooms <= $plan->max_rooms);
    }

    /**
     * The cheapest sets, at most `MAX_SETS`. When their plans pass `MAX_LINES`, each keeps only its cheapest few.
     *
     * @param  list<ConciergeRoomSet>  $sets
     * @return list<ConciergeRoomSet>
     */
    private function shortList(array $sets): array
    {
        usort($sets, fn (ConciergeRoomSet $a, ConciergeRoomSet $b): int => $a->cheapest()->compareTo($b->cheapest()));
        $sets = array_slice($sets, 0, self::MAX_SETS);
        $lines = array_sum(array_map(fn (ConciergeRoomSet $set): int => count($set->plans), $sets));

        return $lines > self::MAX_LINES
            ? array_map(fn (ConciergeRoomSet $set): ConciergeRoomSet => $set->withCheapestPlans(self::PLANS_PER_SET_WHEN_CUT), $sets)
            : $sets;
    }
}
