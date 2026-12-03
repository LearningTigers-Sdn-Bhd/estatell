<?php

namespace App\Data\Packages;

use Spatie\LaravelData\Data;

/**
 * One room or bed line of the selling lodge in the booking page's summary: its room type, its guests and its price parts.
 */
class PackageQuoteRoomData extends Data
{
    /**
     * @param  list<PackageQuotePartData>  $parts
     */
    public function __construct(
        public string $roomType,
        public int $adults,
        public int $children,
        public int $beds,
        public array $parts,
        public string $total,
    ) {}
}
