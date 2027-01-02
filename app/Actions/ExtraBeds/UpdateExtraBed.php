<?php

namespace App\Actions\ExtraBeds;

use App\Actions\Catalogues\UpdateChargeItem;
use App\Enums\ChargingUnit;
use App\Enums\TransactionCategory;
use App\Models\ExtraBed;
use App\Models\User;
use App\Services\ExtraBeds\ExtraBedAvailability;
use App\Services\ExtraBeds\ExtraBedToday;
use Illuminate\Support\Facades\DB;

class UpdateExtraBed
{
    public function __construct(
        private UpdateChargeItem $updateChargeItem,
        private ExtraBedAvailability $availability,
        private ExtraBedToday $extraBedToday,
    ) {}

    /**
     * Save a type of extra bed and its charge item. A new price is for new assignments; assigned beds keep theirs. A
     * type turned off cannot be assigned any more, and assigned beds stay. Returns null when saved. When the new count
     * is below what is assigned on a night from the business date on, it saves nothing and returns that night.
     * See docs/39-extra-beds/01-overview.md#setup.
     *
     * @param  array{name: string, quantity: int, default_amount: ?string, active: bool, tax_ids: list<int>}  $attributes
     * @return array{date: string, assigned: int}|null
     */
    public function __invoke(User $actor, ExtraBed $extraBed, array $attributes): ?array
    {
        return DB::transaction(function () use ($actor, $extraBed, $attributes): ?array {
            $locked = ExtraBed::query()->with(['property', 'chargeItem.transactionCode'])->lockForUpdate()->findOrFail($extraBed->id);
            $over = $attributes['quantity'] < $locked->quantity
                ? $this->availability->firstNightOver($locked, $attributes['quantity'], $this->extraBedToday->date($locked->property))
                : null;

            if ($over !== null) {
                return $over;
            }

            ($this->updateChargeItem)($actor, $locked->chargeItem, [
                'name' => $attributes['name'],
                'category' => TransactionCategory::Fee,
                'default_amount' => $attributes['default_amount'],
                'charging_unit' => ChargingUnit::PerNight,
                'allow_override' => true,
                'auto_add' => false,
                'active' => $attributes['active'],
                'tax_ids' => $attributes['tax_ids'],
            ]);

            $locked->fill(['name' => $attributes['name'], 'quantity' => $attributes['quantity'], 'active' => $attributes['active']]);
            $changes = array_keys($locked->getDirty());
            $locked->save();

            if ($changes !== []) {
                activity()
                    ->performedOn($locked)
                    ->causedBy($actor)
                    ->event('extra_bed.updated')
                    ->withProperties(['property_id' => $locked->property_id, 'changed' => $changes, 'quantity' => $locked->quantity])
                    ->log('Extra bed type updated');
            }

            return null;
        });
    }
}
