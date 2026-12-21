<?php

namespace App\Data\Channels\Dashboard;

use Spatie\LaravelData\Data;

/**
 * One mapped rate of an OTA connection, with the OTA codes.
 */
class AdminMappingData extends Data
{
    public function __construct(
        public string $roomType,
        public string $ratePlan,
        public int $occupancy,
        public string $otaRoomCode,
        public string $otaRateCode,
    ) {}
}
