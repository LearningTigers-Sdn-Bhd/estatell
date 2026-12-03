<?php

namespace App\Data\Packages;

use App\Enums\SellUnit;
use App\Models\RoomType;
use Spatie\LaravelData\Data;

/**
 * One room or bed line of a package stay: the room type, the party, and how many beds for a Bed room type.
 */
class PackageLineInputData extends Data
{
    /**
     * @param  list<int>  $childAges
     */
    public function __construct(
        public int $roomTypeId,
        public int $adults,
        public array $childAges = [],
        public int $beds = 1,
    ) {}

    /**
     * One room of the package booking page at a lodge: a room for the party, or, for a room type sold by the bed, one
     * bed for each adult and a bed of its own for each child (0 adults, 1 child). An unknown room type keeps the
     * party; `CreateBooking` refuses it.
     *
     * @param  list<int>  $childAges
     * @return list<self>
     */
    public static function forRoom(?RoomType $roomType, int $roomTypeId, int $adults, array $childAges = []): array
    {
        if ($roomType?->sell_unit !== SellUnit::Bed) {
            return [new self(roomTypeId: $roomTypeId, adults: $adults, childAges: $childAges)];
        }

        return [
            ...($adults > 0 ? [new self(roomTypeId: $roomTypeId, adults: 1, beds: $adults)] : []),
            ...array_map(fn (int $age): self => new self(roomTypeId: $roomTypeId, adults: 0, childAges: [$age]), $childAges),
        ];
    }

    /**
     * The guests this line adds to the party: one adult per bed, or the room's adults, and the child ages of each unit.
     *
     * @return array{0: int, 1: list<int>}
     */
    public function partyShare(): array
    {
        $units = max(1, $this->beds);

        return [$this->adults * $units, array_merge(...array_fill(0, $units, $this->childAges))];
    }
}
