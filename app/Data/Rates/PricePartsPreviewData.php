<?php

namespace App\Data\Rates;

use Spatie\LaravelData\Data;

/** What one price of the Pricing tab gives while staff type: the hotel's own part, the percent taxes and the total. */
class PricePartsPreviewData extends Data
{
    public function __construct(
        /** The hotel's own part, before tax. */
        public string $own,
        public string $tax,
        public string $total,
    ) {}
}
