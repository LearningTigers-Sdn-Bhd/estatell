<?php

namespace App\Data\Channels\Dashboard;

use Spatie\LaravelData\Data;

/**
 * A tax or fee the OTA lists on a room of the booking. Only shown: estatell works out its own taxes.
 */
class BookingTaxData extends Data
{
    public function __construct(
        public string $name,
        public ?string $total,
        public bool $included,
        public bool $collectedByOta,
    ) {}
}
