<?php

namespace App\Data\Channels\Dashboard;

use Spatie\LaravelData\Data;

/**
 * A value the channels have not caught up with. `key` is room type:rate plan:date:field, with plan 0 for availability. `theirs` is null on the hotel's page.
 */
class InventoryDifferenceData extends Data
{
    public function __construct(
        public string $key,
        public ?string $theirs,
    ) {}
}
