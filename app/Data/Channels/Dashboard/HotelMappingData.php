<?php

namespace App\Data\Channels\Dashboard;

use Spatie\LaravelData\Data;

/**
 * One mapped rate of an OTA connection, on the hotel's page.
 */
class HotelMappingData extends Data
{
    public function __construct(
        public string $roomType,
        public string $ratePlan,
        public int $occupancy,
    ) {}
}
