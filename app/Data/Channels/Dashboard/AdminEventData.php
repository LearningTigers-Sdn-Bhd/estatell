<?php

namespace App\Data\Channels\Dashboard;

use App\Data\Shared\BadgeData;
use Spatie\LaravelData\Data;

/**
 * One line of Latest on the admin Channel Manager overview: an OTA booking or an open alert.
 */
class AdminEventData extends Data
{
    /**
     * @param  string|null  $ota  The OTA's name on a booking, shown with its logo. Null for an alert.
     */
    public function __construct(
        public string $at,
        public ?string $ota,
        public string $propertyCode,
        public string $propertyName,
        public BadgeData $badge,
        public string $text,
    ) {}
}
