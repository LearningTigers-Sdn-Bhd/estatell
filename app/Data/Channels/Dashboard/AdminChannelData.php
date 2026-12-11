<?php

namespace App\Data\Channels\Dashboard;

use App\Data\Channels\ChannelOtaRowData;
use Spatie\LaravelData\Data;

/**
 * One OTA connection on the admin Channel Manager's Channels page.
 */
class AdminChannelData extends Data
{
    /**
     * @param  list<AdminMappingData>  $mappings
     */
    public function __construct(
        public int $id,
        public string $propertyCode,
        public string $propertyName,
        public ?string $since,
        public int $mappedRates,
        public int $bookings,
        public ?string $removalDate,
        public ChannelOtaRowData $ota,
        public array $mappings,
    ) {}
}
