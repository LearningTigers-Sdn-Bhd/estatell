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

    /**
     * The heading of an export: the label and the size of the whole group, as on screen ("Breakfast · 12 rooms · 20
     * adults · 4 children"). Matches `groupSummary()` in `group-summary.ts`.
     */
    public function title(): string
    {
        if ($this->rooms === null) {
            return $this->label.' · '.trans_choice(':count reservation|:count reservations', $this->reservations ?? 0);
        }

        $rooms = $this->rooms;

        return implode(' · ', array_filter([
            $this->label,
            $rooms->rooms > 0 || $rooms->beds === 0 ? trans_choice(':count room|:count rooms', $rooms->rooms) : null,
            $rooms->beds > 0 ? trans_choice(':count bed|:count beds', $rooms->beds) : null,
            $rooms->adults > 0 ? trans_choice(':count adult|:count adults', $rooms->adults) : null,
            $rooms->children > 0 ? trans_choice(':count child|:count children', $rooms->children) : null,
        ]));
    }
}
