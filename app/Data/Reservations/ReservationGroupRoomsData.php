<?php

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;

/**
 * What a group of room rows adds up to: its rooms, its beds sold one by one, and their guests. Cancelled and no-show
 * units are not counted.
 */
class ReservationGroupRoomsData extends Data
{
    public function __construct(
        public int $rooms,
        public int $beds,
        public int $adults,
        public int $children,
    ) {}
}
