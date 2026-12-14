<?php

namespace App\Data\Concierge;

use App\Models\ConciergeQuoteRoom;
use Spatie\LaravelData\Data;

/**
 * One room of a quote link as its page shows it: the room type and who sleeps in it.
 */
class ConciergeQuoteRoomData extends Data
{
    public function __construct(
        public string $roomTypeName,
        public int $adults,
        /** @var list<int> */
        public array $childAges,
    ) {}

    public static function fromRoom(ConciergeQuoteRoom $room): self
    {
        return new self(
            $room->roomType->name,
            $room->adults,
            array_values($room->children->map(fn ($child): int => $child->age)->all()),
        );
    }
}
