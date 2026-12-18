<?php

namespace App\Data\Channels\Dashboard;

use Spatie\LaravelData\Data;

/**
 * One OTA under Booking sources on the admin Channel Manager overview: its new bookings of the last 30 days.
 */
class AdminSourceData extends Data
{
    public function __construct(
        public string $name,
        public int $bookings,
        public string $amount,
        public ?string $currency,
        public int $share,
    ) {}
}
