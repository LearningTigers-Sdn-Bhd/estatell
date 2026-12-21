<?php

namespace App\Data\Channels\Dashboard;

use Spatie\LaravelData\Data;

/**
 * One room of an OTA booking.
 */
class BookingRoomData extends Data
{
    /**
     * @param  array<string, string>  $nights
     */
    public function __construct(
        public ?string $name,
        public ?string $ratePlan,
        public ?string $arrival,
        public ?string $departure,
        public int $adults,
        public int $children,
        public ?string $amount,
        public array $nights,
    ) {}
}
