<?php

namespace App\Services\Concierge;

use App\Data\Kiosk\KioskWalkInRoomData;
use App\Models\RoomType;

/**
 * One room of a room set: its room type and the guests who sleep in it.
 */
final readonly class ConciergeRoomSetRoom
{
    /** @param list<int> $childAges */
    public function __construct(public RoomType $roomType, public int $adults, public array $childAges = []) {}

    public function toWalkInRoom(): KioskWalkInRoomData
    {
        return new KioskWalkInRoomData($this->roomType->id, $this->adults, $this->childAges);
    }
}
