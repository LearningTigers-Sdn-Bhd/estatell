<?php

namespace App\Data\Packages;

use Spatie\LaravelData\Data;

/**
 * What the Add day trip Sheet needs: the lodges with their tours, the booking's party and the date it starts with.
 */
class AddDayTripOptionsData extends Data
{
    /**
     * @param  list<DayTripLodgeData>  $lodges
     * @param  list<int>  $childAges
     */
    public function __construct(
        public array $lodges,
        public int $adults,
        public array $childAges,
        public string $defaultDate,
    ) {}
}
