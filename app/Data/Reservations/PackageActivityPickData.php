<?php

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;

/**
 * One ticked package activity of the booking form: the facility, the day and time (`HH:MM`), and how many places.
 * It is booked In package, with no charge. See docs/09-packages/03-package-activities.md#booking-form.
 */
class PackageActivityPickData extends Data
{
    public function __construct(
        public int $facilityId,
        public string $bookingDate,
        public string $startsAt,
        public string $endsAt,
        public int $quantity,
    ) {}
}
