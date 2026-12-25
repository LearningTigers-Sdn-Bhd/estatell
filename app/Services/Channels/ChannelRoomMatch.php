<?php

namespace App\Services\Channels;

use App\Models\ReservationUnit;

/**
 * Which live units of a reservation stand for the rooms of a revision. See `ChannelRoomMatcher`.
 */
final readonly class ChannelRoomMatch
{
    /**
     * @param  array<int, ReservationUnit>  $kept  The unit of each room, by the room's index. A room with no unit is missing.
     * @param  list<ReservationUnit>  $removed  The units no room stands for.
     * @param  list<ReservationUnit>  $guessed  The removed units that fit a kept room just as well as the unit that was kept.
     */
    public function __construct(
        public array $kept,
        public array $removed,
        public array $guessed,
    ) {}
}
