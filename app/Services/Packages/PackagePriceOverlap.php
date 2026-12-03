<?php

namespace App\Services\Packages;

class PackagePriceOverlap
{
    /**
     * The index of the first row whose arrival period overlaps an earlier row of the same room type for the same paying
     * guests, or null. Both ends of a period count, so a period that starts the day another ends overlaps it. Rows of
     * one period may sit side by side when their pax ranges do not overlap (2 pax, 3–5 pax); a missing end is open.
     *
     * @param  list<array{room_type_id: int|null, arrival_from: string, arrival_to: string, min_pax?: int|null, max_pax?: int|null}>  $prices  Dates as `Y-m-d`.
     */
    public function firstOverlap(array $prices): ?int
    {
        foreach ($prices as $index => $price) {
            foreach (array_slice($prices, 0, $index) as $earlier) {
                if (
                    $earlier['room_type_id'] === $price['room_type_id']
                    && $price['arrival_from'] <= $earlier['arrival_to']
                    && $earlier['arrival_from'] <= $price['arrival_to']
                    && ($price['min_pax'] ?? 1) <= ($earlier['max_pax'] ?? PHP_INT_MAX)
                    && ($earlier['min_pax'] ?? 1) <= ($price['max_pax'] ?? PHP_INT_MAX)
                ) {
                    return $index;
                }
            }
        }

        return null;
    }
}
