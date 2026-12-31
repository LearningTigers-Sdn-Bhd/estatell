<?php

namespace App\Data\Packages;

use Spatie\LaravelData\Data;

/** The Update price parts Dialog: a row for each package room and tour, and the total difference with tax (null when nothing changes). */
class PricePartsUpdatePreviewData extends Data
{
    /**
     * @param  list<PricePartsUpdateRowData>  $rows
     */
    public function __construct(
        public array $rows,
        public ?string $difference,
    ) {}
}
