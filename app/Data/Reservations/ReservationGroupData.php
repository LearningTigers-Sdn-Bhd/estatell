<?php

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;

/**
 * One heading of the grouped reservations list, with the rows of the page under it. The totals are the whole group, on
 * every page. `reservations` is set for a grouping by a reservation field, and `rooms` for one by a room field.
 * `isContinued` is true when the group started on an earlier page.
 */
class ReservationGroupData extends Data
{
    /**
     * @param  list<string>  $rowKeys  The `rowKey` of each row.
     */
    public function __construct(
        public string $key,
        public string $label,
        public ?int $reservations,
        public ?ReservationGroupRoomsData $rooms,
        public bool $isContinued,
        public array $rowKeys,
    ) {}

    /**
     * @param  array{key: string, rows: int, rooms: int, beds: int, adults: int, children: int}  $total
     * @param  list<string>  $rowKeys
     */
    public static function fromTotals(array $total, string $label, bool $listsRooms, bool $isContinued, array $rowKeys): self
    {
        return new self(
            key: $total['key'],
            label: $label,
            reservations: $listsRooms ? null : $total['rows'],
            rooms: $listsRooms ? new ReservationGroupRoomsData($total['rooms'], $total['beds'], $total['adults'], $total['children']) : null,
            isContinued: $isContinued,
            rowKeys: $rowKeys,
        );
    }
}
