<?php

namespace App\Data\Facilities;

use App\Enums\FacilityBookedBy;
use Spatie\LaravelData\Data;

/**
 * One session of the Activity Calendar: an activity on `date` (`Y-m-d`) at one time, with the places its Tentative and
 * Confirmed bookings take, and its guide, boatman and boat. `startsAt` and `endsAt` are `H:i`. `bookedBy` picks the week card's
 * people or item icon. `needsGuide` and `needsBoat` are the activity's settings, which decide the picks and warnings; the boatman pick follows `needsBoat`.
 * `boatSeats` is the picked boat's seats, so the page can warn when more people are booked than the boat holds.
 */
class ActivitySlotData extends Data
{
    public function __construct(
        public int $facilityId,
        public string $facility,
        public string $date,
        public string $startsAt,
        public string $endsAt,
        public int $booked,
        public int $bookings,
        public int $capacity,
        public string $unit,
        public FacilityBookedBy $bookedBy,
        public bool $isSession,
        public bool $needsGuide,
        public bool $needsBoat,
        public ?int $guideId,
        public ?int $boatmanId,
        public ?int $boatId,
        public ?int $boatSeats,
    ) {}
}
