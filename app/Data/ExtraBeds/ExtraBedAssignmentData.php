<?php

namespace App\Data\ExtraBeds;

use App\Data\Shared\BadgeData;
use Spatie\LaravelData\Data;

/** One assigned bed on the Extra beds page: which room and guest have it, and when. */
class ExtraBedAssignmentData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $room,
        /** Who sleeps on it. Null when not set or not visible to the user. */
        public ?string $guest,
        public int $reservationId,
        public string $reference,
        public string $startsOn,
        public string $endsOn,
        public BadgeData $status,
    ) {}
}
