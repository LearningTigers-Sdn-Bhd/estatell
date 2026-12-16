<?php

namespace App\Data\Packages;

use Spatie\LaravelData\Data;

/**
 * What the Add stay to trip dialog needs: the lodges the user can book from this lodge, the reservation's live rooms
 * (copied to the new stay; each prices its quote), and the trip's live stays, whose nights the new stay must not
 * overlap, and the lodge's business date, the earliest start. Dates are `Y-m-d`.
 */
class AddTripStayOptionsData extends Data
{
    /**
     * @param  list<TripLodgeOptionData>  $lodges
     * @param  list<array{adults: int, childAges: list<int>}>  $rooms
     * @param  list<array{name: string, arrival: string, departure: string}>  $stays
     */
    public function __construct(
        public array $lodges,
        public array $rooms,
        public array $stays,
        public string $today,
    ) {}
}
