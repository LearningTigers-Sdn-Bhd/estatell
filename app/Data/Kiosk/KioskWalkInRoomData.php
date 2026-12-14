<?php

namespace App\Data\Kiosk;

use Spatie\LaravelData\Data;

/**
 * One room of a walk-in: its room type and the guests who sleep in it. The dates come from the walk-in search
 * (`KioskWalkInData`), shared by every room. See docs/35-ai-assistant/03-places-and-routes.md#room-sets.
 */
class KioskWalkInRoomData extends Data
{
    /** @param list<int> $childAges */
    public function __construct(public int $roomTypeId, public int $adults, public array $childAges = []) {}

    /**
     * The one room of a search that books a single room, with the search's party.
     */
    public static function forSearch(int $roomTypeId, KioskWalkInData $search): self
    {
        return new self($roomTypeId, $search->adults, $search->childAges);
    }
}
