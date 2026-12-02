<?php

namespace App\Data\UnitOwners;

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
}
