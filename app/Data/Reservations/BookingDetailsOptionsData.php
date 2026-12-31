<?php

namespace App\Data\Reservations;

use App\Models\Reservation;
use App\Services\Reservations\BookingDetailLocks;
use App\Services\Reservations\BookingSourceOptions;
use Spatie\LaravelData\Data;

/**
 * What the Edit booking details Sheet needs besides the company, sales person and market segment lists: the sources the
 * booking can have, its own one included, and which fields are locked.
 */
class BookingDetailsOptionsData extends Data
{
    public function __construct(
        /** @var list<BookingSourceOptionData> */
        public array $sources,
        public bool $sourceLocked,
        public bool $referenceLocked,
    ) {}

    public static function forReservation(Reservation $reservation, bool $canViewCompany): self
    {
        $locks = app(BookingDetailLocks::class);

        return new self(
            sources: app(BookingSourceOptions::class)->forReservation($reservation, $canViewCompany),
            sourceLocked: $locks->locksSource($reservation),
            referenceLocked: $locks->locksReference($reservation),
        );
    }
}
