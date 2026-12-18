<?php

namespace App\Data\Channels\Dashboard;

use Spatie\LaravelData\Data;

/**
 * What estatell sends the channels for one rate plan on one date. `rate` is null when the date has no price.
 */
class InventoryDayData extends Data
{
    /**
     * @param  array<int, string>|null  $rates  The price by adults, for a plan sent per person. `rate` is the top one.
     */
    public function __construct(
        public ?string $rate,
        public bool $stopSell,
        public bool $closedToArrival,
        public bool $closedToDeparture,
        public int $minStay,
        public int $maxStay,
        public ?array $rates = null,
    ) {}
}
