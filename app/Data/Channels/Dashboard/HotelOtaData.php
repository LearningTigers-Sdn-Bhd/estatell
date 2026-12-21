<?php

namespace App\Data\Channels\Dashboard;

use App\Data\Shared\BadgeData;
use Spatie\LaravelData\Data;

/**
 * One OTA on the hotel's Channel Manager page: the OTA, the hotel's ID on it, whether it is connected and whether its
 * rooms and rates are mapped. See docs/21-channels/08-channel-manager-pages.md#hotel-page.
 */
class HotelOtaData extends Data
{
    public function __construct(
        public string $name,
        public ?string $hotelId,
        public BadgeData $connection,
        public BadgeData $mapping,
    ) {}
}
