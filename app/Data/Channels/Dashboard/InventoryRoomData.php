<?php

namespace App\Data\Channels\Dashboard;

use Spatie\LaravelData\Data;

/**
 * One room type of the inventory grid. `available` follows the dates of the grid.
 */
class InventoryRoomData extends Data
{
    /**
     * @param  list<int|null>  $available
     * @param  list<InventoryPlanData>  $plans
     */
    public function __construct(
        public int $id,
        public string $name,
        public array $available,
        public array $plans,
    ) {}
}
