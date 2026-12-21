<?php

namespace App\Data\BookingEngine;

use Spatie\LaravelData\Data;

/**
 * How many of one room type on one rate plan a guest chose, before anyone is placed in them.
 */
class ChosenRoomData extends Data
{
    public function __construct(
        public int $roomTypeId,
        public int $ratePlanId,
        public int $quantity,
    ) {}
}
