<?php

namespace App\Data\Packages;

use App\Data\Facilities\TourOptionData;
use App\Models\Property;
use Spatie\LaravelData\Data;

/**
 * A lodge the user can book a day trip at, with its tours.
 */
class DayTripLodgeData extends Data
{
    /**
     * @param  list<TourOptionData>  $tours
     */
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public array $tours,
    ) {}

    /**
     * @param  list<TourOptionData>  $tours
     */
    public static function fromModel(Property $lodge, array $tours): self
    {
        return new self($lodge->id, $lodge->code, $lodge->name, $tours);
    }
}
