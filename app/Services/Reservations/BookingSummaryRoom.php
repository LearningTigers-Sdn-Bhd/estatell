<?php

namespace App\Services\Reservations;

/**
 * One row of the Rooms table of a proforma: a room with its main guest and guest count, or a facility booking of an
 * event with its times and quantity. `name` ends with the status of a Cancelled, NoShow or Tentative one. `note` prints
 * small under the name. `ownDates` marks a room whose dates differ from the rest of the stay.
 */
final readonly class BookingSummaryRoom
{
    public function __construct(
        public string $dates,
        public string $name,
        public string $detail,
        public string $quantity,
        public ?string $note = null,
        public bool $ownDates = false,
    ) {}
}
