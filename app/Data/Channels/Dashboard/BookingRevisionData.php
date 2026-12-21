<?php

namespace App\Data\Channels\Dashboard;

use App\Data\Shared\BadgeData;
use Spatie\LaravelData\Data;

/**
 * One message of an OTA booking: new, modified or cancelled.
 */
class BookingRevisionData extends Data
{
    public function __construct(
        public int $id,
        public BadgeData $kind,
        public string $receivedAt,
        public bool $saved,
    ) {}
}
