<?php

namespace App\Data\UnitOwners;

use App\Models\Room;
use Spatie\LaravelData\Data;

/**
 * One unit of the owner calendar with a cell per day of the month.
 */
class OwnerCalendarRowData extends Data
{
    /**
     * @param  list<OwnerCalendarCellData>  $cells
     */
    public function __construct(
        public int $roomId,
        public string $roomNumber,
        public string $roomTypeName,
        public array $cells,
    ) {}

    /** @param list<OwnerCalendarCellData> $cells */
    public static function forRoom(Room $room, array $cells): self
    {
        return new self($room->id, $room->number, $room->roomType->name, $cells);
    }
}
