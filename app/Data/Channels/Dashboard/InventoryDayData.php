<?php

namespace App\Data\Channels\Dashboard;

use Spatie\LaravelData\Data;

/**
 * What estatell sends the channels for one rate plan on one date. `rate` is null when the date has no price.
 */
class InventoryDayData extends Data
{
    public function __construct(
        public ?string $rate,
        public bool $stopSell,
        public bool $closedToArrival,
        public bool $closedToDeparture,
        public int $minStay,
        public int $maxStay,
    ) {}
}
