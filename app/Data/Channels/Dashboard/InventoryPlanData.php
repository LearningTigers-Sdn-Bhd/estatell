<?php

namespace App\Data\Channels\Dashboard;

use Spatie\LaravelData\Data;

/**
 * One rate plan row of the inventory grid. `days` follow the dates of the grid.
 */
class InventoryPlanData extends Data
{
    /**
     * @param  list<InventoryDayData>  $days
     * @param  list<InventoryChannelData>  $channels  The channels the plan is mapped to, live first.
     */
    public function __construct(
        public int $id,
        public string $name,
        public int $adults,
        public array $days,
        public array $channels = [],
    ) {}
}
