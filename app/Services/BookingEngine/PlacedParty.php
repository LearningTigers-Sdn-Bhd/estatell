<?php

namespace App\Services\BookingEngine;

/**
 * Who sleeps in each room, in the order of the rooms, and who has no room yet. `childAges` holds every guest entered as a
 * child, also one who counts as an adult.
 */
class PlacedParty
{
    /**
     * @param  list<array{adults: int, childAges: list<int>}>  $rooms
     * @param  list<int>  $unplacedChildAges
     */
    public function __construct(
        public readonly array $rooms,
        public readonly int $unplacedAdults,
        public readonly array $unplacedChildAges,
    ) {}

    public function isComplete(): bool
    {
        return $this->unplacedAdults === 0 && $this->unplacedChildAges === [];
    }
}
