<?php

namespace App\Services\Concierge;

use Brick\Money\Money;

/**
 * Rooms that together fit a party no single room fits, and the plans they can all be booked on, cheapest first.
 */
final readonly class ConciergeRoomSet
{
    /**
     * @param  list<ConciergeRoomSetRoom>  $rooms
     * @param  non-empty-list<ConciergeRoomSetPlan>  $plans
     */
    public function __construct(public array $rooms, public array $plans) {}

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
