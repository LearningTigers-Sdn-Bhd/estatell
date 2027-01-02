<?php

namespace App\Actions\ExtraBeds;

use App\Actions\Catalogues\CreateChargeItem;
use App\Enums\ChargingUnit;
use App\Enums\TransactionCategory;
use App\Models\ExtraBed;
use App\Models\Property;
use App\Models\User;
use App\Services\Onboarding\DerivedTransactionCode;
use Illuminate\Support\Facades\DB;

class CreateExtraBed
{
    public function __construct(
        private CreateChargeItem $createChargeItem,
        private DerivedTransactionCode $derivedCode,
    ) {}

    /**
     * Add a type of extra bed and its own charge item in one transaction. The charge item takes the type's name, a code
     * derived from it and the Fee category, and is priced per night. A null `default_amount` is a free type. Logs
     * `extra_bed.created`. See docs/39-extra-beds/01-overview.md#setup.
     *
     * @param  array{name: string, quantity: int, default_amount: ?string, active: bool, tax_ids: list<int>}  $attributes
     */
    public function __invoke(Property $property, User $actor, array $attributes): ExtraBed
    {
        return DB::transaction(function () use ($property, $actor, $attributes): ExtraBed {
            $chargeItem = ($this->createChargeItem)($property, $actor, [
                'name' => $attributes['name'],
                'code' => $this->derivedCode->forName($property, $attributes['name'], 'EXTRA_BED'),
                'category' => TransactionCategory::Fee,
                'default_amount' => $attributes['default_amount'],
                'charging_unit' => ChargingUnit::PerNight,
                'allow_override' => true,
                'auto_add' => false,
                'active' => $attributes['active'],
                'tax_ids' => $attributes['tax_ids'],
            ]);

            $extraBed = new ExtraBed(['name' => $attributes['name'], 'quantity' => $attributes['quantity'], 'active' => $attributes['active']]);
            $extraBed->property_id = $property->id;
            $extraBed->charge_item_id = $chargeItem->id;
            $extraBed->save();

            activity()
                ->performedOn($extraBed)
                ->causedBy($actor)
                ->event('extra_bed.created')
                ->withProperties(['property_id' => $property->id, 'name' => $extraBed->name, 'quantity' => $extraBed->quantity])
                ->log('Extra bed type created');

            return $extraBed;
        });
    }
}
