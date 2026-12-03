<?php

namespace App\Services\Catalogues;

use App\Enums\SellUnit;
use App\Enums\TaxRateType;
use App\Models\ReservationUnit;
use App\Models\RoomType;
use App\Models\Tax;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * The taxes of a dorm bed night. A flat tax with a **Rate per dorm bed** (`bed_rate`) charges that amount on a unit of
 * a room type sold by the bed, and a bed rate of 0 leaves the tax out. With no bed rate a bed is charged like a room.
 * Other units and percent taxes keep their taxes. The sell unit of each room type is read once. See
 * docs/06-catalogues/03-taxes.md#dorm-beds.
 */
class BedTaxRates
{
    /** @var array<int, bool> */
    private array $isBed = [];

    /**
     * @param  Collection<int, Tax>  $taxes
     * @return Collection<int, Tax>
     */
    public function for(Collection $taxes, ReservationUnit $unit): Collection
    {
        if (! $taxes->contains(fn (Tax $tax): bool => $tax->bed_rate !== null) || ! $this->isBed($unit)) {
            return $taxes;
        }

        return $taxes
            ->map(fn (Tax $tax): Tax => $tax->bed_rate === null || $tax->rate_type !== TaxRateType::Flat ? $tax : (clone $tax)->setAttribute('rate', $tax->bed_rate))
            ->reject(fn (Tax $tax): bool => BigDecimal::of((string) $tax->rate)->isZero())
            ->values();
    }

    private function isBed(ReservationUnit $unit): bool
    {
        if ($unit->relationLoaded('roomType') && $unit->roomType !== null) {
            return $unit->roomType->sell_unit === SellUnit::Bed;
        }

        return $this->isBed[(int) $unit->room_type_id] ??= RoomType::query()->whereKey($unit->room_type_id)->first(['id', 'sell_unit'])?->sell_unit === SellUnit::Bed;
    }
}
