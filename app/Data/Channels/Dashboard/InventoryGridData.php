<?php

namespace App\Data\Channels\Dashboard;

use Spatie\LaravelData\Data;

/**
 * The inventory grid: what estatell sends the channels.
 */
class InventoryGridData extends Data
{
    /**
     * @param  list<string>  $dates
     * @param  list<InventoryRoomData>  $rooms
     */
    public function __construct(
        public string $from,
        public array $dates,
        public array $rooms,
    ) {}
}
