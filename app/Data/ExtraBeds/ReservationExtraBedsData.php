<?php

namespace App\Data\ExtraBeds;

use Spatie\LaravelData\Data;

/**
 * The Extra beds section of the reservation's Add-ons tab.
 */
class ReservationExtraBedsData extends Data
{
    public function __construct(
        /** @var list<UnitExtraBedData> */
        public array $beds,
        /** @var list<ExtraBedOptionData> */
        public array $options,
        /** @var list<ExtraBedUnitData> The rooms that can take a bed. */
        public array $units,
        /** The first night a bed can be assigned for. */
        public string $today,
    ) {}
}
