<?php

namespace App\Data\Reservations;

use App\Models\ReservationUnit;
use Spatie\LaravelData\Data;

/**
 * One guest the Swap room form can pick. Expects `reservation.booker`, `guests.guest` (the primary guest) and `roomType`.
 */
class UnitSwapOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $room,
        public string $roomType,
        public string $guest,
        public string $status,
        public string $arrival,
        public string $departure,
        public bool $sameDates,
    ) {}

    public static function fromModel(ReservationUnit $unit, string $room, bool $sameDates): self
    {
        return new self(
            id: $unit->id,
            room: $room,
            roomType: $unit->roomType->name,
            guest: ($unit->guests->first()->guest ?? $unit->reservation->booker)->full_name,
            status: $unit->status->label(),
            arrival: $unit->arrival_date->toDateString(),
            departure: $unit->departure_date->toDateString(),
            sameDates: $sameDates,
        );
    }
}
