<?php

namespace App\Actions\Boats;

use App\Enums\ChargingUnit;
use App\Models\ChargeItem;
use App\Models\Property;
use App\Models\User;
use App\Services\Transportation\TransportFares;

class SetCharterChargeItem
{
    public function __construct(private TransportFares $fares) {}

    /**
     * Pick the charge item a Charter boat trip adds once, or none (null). It must be an available fare of the property
     * charged once per trip; returns false otherwise and writes nothing. The item already picked is kept, fare or not. Logs `boats.charter_item_set`.
     */
    public function __invoke(User $actor, Property $property, ?int $chargeItemId): bool
    {
        $settings = $property->settings;

        if ($settings === null) {
            return false;
        }

        if ($settings->charter_charge_item_id === $chargeItemId) {
            return true;
        }

        $chargeItem = $chargeItemId === null ? null : ChargeItem::query()->where('property_id', $property->id)->with('transactionCode')->find($chargeItemId);

        if ($chargeItemId !== null && ($chargeItem === null || ! $this->fares->fits($chargeItem, ChargingUnit::PerItem))) {
            return false;
        }

        $settings->update(['charter_charge_item_id' => $chargeItemId]);

        activity()
            ->performedOn($property)
            ->causedBy($actor)
            ->event('boats.charter_item_set')
            ->withProperties(['property_id' => $property->id, 'charge_item_id' => $chargeItemId])
            ->log('Charter boat charge set');

        return true;
    }
}
