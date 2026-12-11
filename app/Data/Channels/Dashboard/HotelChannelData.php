<?php

namespace App\Data\Channels\Dashboard;

use App\Data\Shared\BadgeData;
use Spatie\LaravelData\Data;

/**
 * One channel on the hotel's Channel Manager page. It holds no IDs and no errors.
 */
class HotelChannelData extends Data
{
    /**
     * @param  list<HotelMappingData>  $mappings
     */
    public function __construct(
        public string $name,
        public BadgeData $status,
        public ?string $since,
        public int $bookings,
        public array $mappings,
    ) {}
}
