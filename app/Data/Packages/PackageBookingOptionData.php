<?php

namespace App\Data\Packages;

use App\Data\Reservations\RatePlanOptionData;
use Spatie\LaravelData\Data;

/**
 * A package the New package booking page can book: its fixed nights, its suggested stays in order, who can use it
 * (`access`: the plan's company access, as the booking form reads it), and the lodge that sells it (this lodge, or
 * another group lodge, whose own quote prices it).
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
        public int $lodgeId,
        public string $lodgeCode,
        public string $lodgeName,
    ) {}
}
