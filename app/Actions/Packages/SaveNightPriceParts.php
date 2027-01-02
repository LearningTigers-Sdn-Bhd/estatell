<?php

namespace App\Actions\Packages;

use App\Models\ReservationUnit;
use App\Models\UnitNight;
use App\Services\Rates\Pricing\NightPricePart;
use Illuminate\Support\Collection;

/**
 * Writes the price parts of booked nights (`booked_price_parts`). The caller holds the transaction and the unit's lock.
 * See docs/09-packages/06-price-parts.md#bookings.
 */
class SaveNightPriceParts
{
    /**
     * Replace the parts of one night with the ones it was quoted with.
     *
     * @param  list<NightPricePart>  $parts
     */
    public function __invoke(UnitNight $night, array $parts): void
    {
        $night->priceParts()->delete();
        $night->priceParts()->createMany(array_map(fn (NightPricePart $part): array => $part->toColumns(), $parts));
        $night->unsetRelation('priceParts');
    }

    /**
     * Carry the parts of a package's nights to its new dates, in order, as the prices are carried. Every other night of
     * the unit keeps none.
     *
     * @param  Collection<int, UnitNight>  $before  The package nights before the change, in date order, with `priceParts`.
     * @param  list<string>  $dates  The dates (Y-m-d) the package nights are on now.
     */
    public function carry(ReservationUnit $unit, Collection $before, array $dates): void
    {
        if ($before->every(fn (UnitNight $night): bool => $night->priceParts->isEmpty())) {
            return;
        }

        $nights = $unit->nights()->get()->keyBy(fn (UnitNight $night): string => $night->date->toDateString());

        foreach ($nights as $night) {
            $night->priceParts()->delete();
        }

        foreach ($dates as $index => $date) {
            $parts = $before[$index]->priceParts;
            $nights->get($date)?->priceParts()->createMany($parts->map(fn ($part): array => $part->only($part->getFillable()))->all());
        }
    }
}
