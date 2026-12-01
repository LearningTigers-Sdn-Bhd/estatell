<?php

namespace App\Data\Boats;

use App\Data\Reports\BoatManifestRow;
use Spatie\LaravelData\Data;

/**
 * One group of the Boats board: a sailing (`kind` sailing), the charter trips (`charter`), the own boat trips (`own`), the boat
 * jobs (`jobs`, with `jobs` set and no rows) or the units with no boat set (`not_set`). A sailing group names its boat, crew, time and seats, and carries what the group menu needs:
 * `departureId` and `sailingId` (null for the main sailing that is not stored yet), `hasStored` (the departure has stored
 * sailings on the date, so Reset to timetable shows) and `canRemove` (an added boat or an extra trip with no guests). `cancelled` shows the
 * departure muted with Undo; `departureGuests` is every guest booked on the departure that date (Cancel trip is refused while
 * any); `isExtra` marks an extra trip; `isMain` marks the main sailing of a departure, the only group with Cancel trip;
 * `departureBoats` counts the departure's running boats that date, so Cancel trip says "(all boats)"; `leavesAt` and `arrivesAt` fill the Change time Dialog and the header, with
 * `pickupPoint` (the jetty) and `timeChanged` (the date has its own time). `taken` counts the guests of the
 * rows. See docs/24-transportation/08-boat-trips-board.md.
 */
class BoatBoardGroupData extends Data
{
    /**
     * @param  list<string>  $assistants
     * @param  list<int>  $assistantIds
     * @param  list<BoatManifestRow>  $rows
     * @param  list<BoatJobData>  $jobs
     */
    public function __construct(
        public string $key,
        public string $kind,
        public ?string $direction,
        public ?string $directionLabel,
        public ?string $time,
        public ?string $title,
        public ?string $times,
        public ?string $boat,
        public ?string $inCharge,
        public array $assistants,
        public int $taken,
        public ?int $seats,
        public ?int $departureId,
        public ?int $sailingId,
        public bool $hasStored,
        public bool $canRemove,
        public bool $cancelled,
        public bool $isExtra,
        public int $departureGuests,
        public bool $isMain,
        public int $departureBoats,
        public ?string $leavesAt,
        public ?string $arrivesAt,
        public ?string $pickupPoint,
        public bool $timeChanged,
        public ?int $boatId,
        public ?int $inChargeId,
        public array $assistantIds,
        public array $rows,
        public array $jobs = [],
    ) {}
}
