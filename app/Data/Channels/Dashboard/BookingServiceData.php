<?php

namespace App\Data\Channels\Dashboard;

use Spatie\LaravelData\Data;

/**
 * An add-on the guest booked with the OTA, such as breakfast. Only shown: the OTA's amount already carries it.
 */
class BookingServiceData extends Data
{
    public function __construct(
        public string $name,
        public ?int $persons,
        public ?int $nights,
        public ?string $total,
    ) {}
}
