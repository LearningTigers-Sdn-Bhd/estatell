<?php

namespace App\Data\Channels\Dashboard;

use Spatie\LaravelData\Data;

/**
 * One channel a rate plan row is mapped to, at one number of adults. The channel gets the plan's price for those
 * adults: estatell sends no channel markup.
 */
class InventoryChannelData extends Data
{
    public function __construct(
        public int $connectionId,
        public string $name,
        public int $occupancy,
        public bool $isLive,
    ) {}
}
