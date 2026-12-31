<?php

namespace App\Services\Packages;

use App\Models\PaymentMethod;
use App\Models\Property;

/**
 * The payment method another lodge of a trip uses for the one picked here. It writes nothing. See
 * docs/09-packages/04-cross-property-packages.md#pay-the-trip.
 */
class TripLodgeMethod
{
    /**
     * The lodge's own method for the one picked here: itself at its own lodge; elsewhere the active method of the same type
     * and name, else the only active one of that type. Null when there is none, or more than one with no matching name.
     */
    public function at(Property $lodge, PaymentMethod $picked): ?PaymentMethod
    {
        if ($lodge->id === $picked->property_id) {
            return $picked;
        }

        $sameType = PaymentMethod::query()->where('property_id', $lodge->id)->where('type', $picked->type)->where('active', true)->get();

        return $sameType->first(fn (PaymentMethod $method): bool => mb_strtolower(trim($method->name)) === mb_strtolower(trim($picked->name)))
            ?? ($sameType->count() === 1 ? $sameType->first() : null);
    }
}
