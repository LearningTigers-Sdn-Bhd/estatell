<?php

namespace App\Services\BookingEngine;

use App\Enums\SellUnit;
use App\Models\RoomType;
use InvalidArgumentException;

/**
 * Decides who sleeps where, with no prices. Every room first takes one real adult, so a child who counts as an adult never
 * sleeps alone. Then the rooms fill in order: adults, children who count as adults, and children in the child places. A
 * dorm bed takes one adult only. See docs/29-booking-engine/02-api.md#party-placement.
 */
class PartyPlacement
{
    /**
     * @param  list<RoomType>  $roomTypes  One for each room.
     * @param  int  $adults  The real adults, at least one for each room.
     * @param  list<int>  $agesAsAdults  The children who take an adult's place.
     * @param  list<int>  $childAges  The children who take a child's place.
     */
    public function place(array $roomTypes, int $adults, array $agesAsAdults, array $childAges): PlacedParty
    {
        if (count($roomTypes) > $adults) {
            throw new InvalidArgumentException('Every room needs an adult.');
        }

        $adults -= count($roomTypes);
        $rooms = [];

        foreach ($roomTypes as $roomType) {
            if ($roomType->sell_unit === SellUnit::Bed) {
                $rooms[] = ['adults' => 1, 'childAges' => []];

                continue;
            }

            $moreAdults = min($adults, $roomType->max_adults - 1);
            $adults -= $moreAdults;
            $rooms[] = ['adults' => 1 + $moreAdults, 'childAges' => [
                ...array_splice($agesAsAdults, 0, $roomType->max_adults - 1 - $moreAdults),
                ...array_splice($childAges, 0, $roomType->max_children),
            ]];
        }

        return new PlacedParty($rooms, $adults, [...$agesAsAdults, ...$childAges]);
    }
}
