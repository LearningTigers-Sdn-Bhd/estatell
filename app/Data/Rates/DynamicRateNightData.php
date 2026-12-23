<?php

namespace App\Data\Rates;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

/** One night of the dynamic rates preview, with the occupancy of each room type as a whole percent. */
class DynamicRateNightData extends Data
{
    /**
     * @param  array<int, int>  $occupancy  Percent by room type id
     */
    public function __construct(
        public string $date,
        #[LiteralTypeScriptType('Record<number, number>')]
        public array $occupancy,
    ) {}
}
