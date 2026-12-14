<?php

namespace App\Services\Concierge;

use Brick\Money\Money;

/**
 * Rooms that together fit a party no single room fits, and the plans they can all be booked on, cheapest first.
 */
final readonly class ConciergeRoomSet
{
    /**
     * @param  non-empty-list<ConciergeRoomSetRoom>  $rooms
     * @param  non-empty-list<ConciergeRoomSetPlan>  $plans
     */
    public function __construct(public array $rooms, public array $plans) {}

    /**
     * The set's name, as the chat lists it: "2× Deluxe Double" or "Deluxe Double + Single".
     */
    public function label(): string
    {
        return self::labelFor(array_map(fn (ConciergeRoomSetRoom $room): string => $room->roomType->name, $this->rooms));
    }

    /**
     * The name of rooms listed by room type name, in order; a type used more than once is counted ("2× Deluxe Double").
     *
     * @param  list<string>  $names
     */
    public static function labelFor(array $names): string
    {
        return implode(' + ', array_map(
            fn (string $name, int $count): string => $count > 1 ? "{$count}× {$name}" : $name,
            array_keys(array_count_values($names)),
            array_count_values($names),
        ));
    }

    /**
     * The room type ids of the set, sorted, to match it against the ids a tool sends.
     *
     * @return list<int>
     */
    public function roomTypeIds(): array
    {
        $ids = array_map(fn (ConciergeRoomSetRoom $room): int => $room->roomType->id, $this->rooms);
        sort($ids);

        return $ids;
    }

    public function cheapest(): Money
    {
        return $this->plans[0]->total;
    }

    /**
     * The same rooms with only their `$count` cheapest plans.
     *
     * @param  int<1, max>  $count
     */
    public function withCheapestPlans(int $count): self
    {
        return new self($this->rooms, [$this->plans[0], ...array_slice($this->plans, 1, $count - 1)]);
    }
}
