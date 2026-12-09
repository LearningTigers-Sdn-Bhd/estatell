<?php

namespace App\Services\Reports;

use App\Enums\SellUnit;
use App\Models\Property;
use App\Models\RoomType;
use App\Services\Availability\AvailabilityService;
use Carbon\CarbonImmutable;

/**
 * The rooms and beds on sale on each date: the active units of every room type that no open block takes off the
 * night, as the night audit counts rooms available. Used by History & forecast and Rooms on books.
 */
class RoomSupply
{
    public function __construct(private AvailabilityService $availability) {}

    /**
     * The rooms and beds together.
     *
     * @return array<string, int> Keyed by `Y-m-d`, both dates included.
     */
    public function between(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_map(fn (array $supply): int => $supply['rooms'] + $supply['beds'], $this->bySellUnit($property, $from, $to));
    }

    /**
     * The private rooms and the dorm beds apart.
     *
     * @return array<string, array{rooms: int, beds: int}> Keyed by `Y-m-d`, both dates included.
     */
    public function bySellUnit(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $roomTypes = RoomType::query()->where('property_id', $property->id)->get()->keyBy('id');
        $supply = [];

        foreach ($this->availability->nightsForRoomTypes($roomTypes, $from, $to->addDay()) as $roomTypeId => $nights) {
            $unit = $roomTypes[$roomTypeId]->sell_unit === SellUnit::Bed ? 'beds' : 'rooms';

            foreach ($nights as $night) {
                $date = $night->date->toDateString();
                $supply[$date] ??= ['rooms' => 0, 'beds' => 0];
                $supply[$date][$unit] += max(0, $night->total - $night->blocked);
            }
        }

        return $supply;
    }
}
