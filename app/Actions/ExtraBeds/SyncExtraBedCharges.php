<?php

namespace App\Actions\ExtraBeds;

use App\Models\UnitExtraBed;
use Carbon\CarbonImmutable;

class SyncExtraBedCharges
{
    /**
     * Make the add-on rows of one extra bed match its nights and price: one row per night from the business date on, and
     * none when it is free. A posted row stays as it is. The rows then post like any add-on (`addon:{id}`). Call it
     * inside the caller's transaction, with the unit row locked. See docs/39-extra-beds/01-overview.md#charges.
     */
    public function __invoke(UnitExtraBed $bed, CarbonImmutable $businessDate): void
    {
        $free = (float) $bed->unit_amount <= 0;
        $first = $bed->starts_on->max(CarbonImmutable::parse($businessDate->toDateString()));

        $bed->addOns()->whereNull('folio_line_id')
            ->when(! $free, fn ($query) => $query->where(fn ($outside) => $outside
                ->whereDate('service_date', '<', $bed->starts_on->toDateString())
                ->orWhereDate('service_date', '>=', $bed->ends_on->toDateString())))
            ->delete();

        if ($free) {
            return;
        }

        $bed->addOns()->whereNull('folio_line_id')->update(['unit_amount' => $bed->unit_amount]);
        $existing = $bed->addOns()->pluck('service_date')->map(fn (mixed $date): string => $date->toDateString())->all();
        $chargeItemId = $bed->extraBed()->firstOrFail()->charge_item_id;

        for ($night = $first; $night->lt($bed->ends_on); $night = $night->addDay()) {
            if (! in_array($night->toDateString(), $existing, true)) {
                $bed->addOns()->make([
                    'charge_item_id' => $chargeItemId,
                    'quantity' => 1,
                    'unit_amount' => $bed->unit_amount,
                    'service_date' => $night->toDateString(),
                ])->forceFill(['reservation_unit_id' => $bed->reservation_unit_id])->save();
            }
        }
    }
}
