<?php

namespace App\Data\Channels\Dashboard;

use Spatie\LaravelData\Data;

/**
 * Whether the channels hold what estatell sends. `ok` is false when they could not be read.
 */
class InventoryCheckData extends Data
{
    /**
     * @param  list<InventoryDifferenceData>  $differences
     */
    public function __construct(
        public bool $ok,
        public string $checkedAt,
        public array $differences,
    ) {}
}
