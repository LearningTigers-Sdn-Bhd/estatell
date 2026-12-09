<?php

namespace App\Data\Reports;

use App\Enums\SellUnit;
use Spatie\LaravelData\Attributes\Hidden;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\Hidden as HiddenFromTypeScript;

/**
 * One row of Occupancy › By room type: one room type over the dates. The property names are the column keys of
 * `ReportKey::OccupancyByRoomType`. `key` is the room type id. `available` and `sold` are room nights or bed nights, `pax`
 * guest nights. `occupancy` is null when nothing was on sale. `sell_unit` picks the section and is not sent to the page.
 */
class OccupancyRoomTypeRow extends Data implements ReportRow
{
    public function __construct(
        public int $key,
        public string $room_type,
        public int $available,
        public int $sold,
        public int $pax,
        public ?string $occupancy,
        #[Hidden, HiddenFromTypeScript]
        public SellUnit $sell_unit = SellUnit::Room,
    ) {}

    /**
     * @return array<string, string>
     */
    public function cells(): array
    {
        return [
            'room_type' => $this->room_type,
            'available' => (string) $this->available,
            'sold' => (string) $this->sold,
            'pax' => (string) $this->pax,
            'occupancy' => $this->occupancy === null ? '—' : number_format((float) $this->occupancy, 2),
        ];
    }

    /**
     * @return array<string, int|float|string>
     */
    public function values(): array
    {
        return [
            'room_type' => $this->room_type,
            'available' => $this->available,
            'sold' => $this->sold,
            'pax' => $this->pax,
            'occupancy' => $this->occupancy === null ? '' : round((float) $this->occupancy, 2),
        ];
    }
}
