<?php

namespace App\Data\Packages;

use App\Data\Reservations\RatePlanOptionData;
use Spatie\LaravelData\Data;

/**
 * A package the New package booking page can book: its fixed nights, its suggested stays in order, and who can
 * use it (`access`: the plan's company access, as the booking form reads it).
 */
class PackageBookingOptionData extends Data
{
    /**
     * @param  list<PackageBookingLegOptionData>  $legs
     */
    public function __construct(
        public int $id,
        public string $name,
        public int $fixedNights,
        public array $legs,
        public RatePlanOptionData $access,
    ) {}
}
