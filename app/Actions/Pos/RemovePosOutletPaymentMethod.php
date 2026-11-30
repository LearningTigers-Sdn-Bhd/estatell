<?php

namespace App\Actions\Pos;

use App\Enums\PosShiftStatus;
use App\Enums\PosTenderType;
use App\Models\PosOutlet;
use App\Models\PosOutletPaymentMethod;
use App\Models\PosShift;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Stop offering a payment method at one outlet. Only the outlet row is deleted: the property payment method stays, and
 * past payments point at it, not at this row. The last active cash method is refused while a shift is not closed
 * (`cash_payment_method_in_use`). A row of another outlet or property is refused (`payment_method_invalid`).
 */
class RemovePosOutletPaymentMethod
{
    public function __invoke(User $actor, Property $property, PosOutlet $outlet, PosOutletPaymentMethod $row): PosActionResult
    {
        return DB::transaction(function () use ($actor, $property, $outlet, $row): PosActionResult {
            $outlet = PosOutlet::query()->where('property_id', $property->id)->whereKey($outlet->id)->lockForUpdate()->first();
            $row = $outlet === null ? null : $outlet->paymentMethods()->whereKey($row->id)->lockForUpdate()->first();

            if ($outlet === null || $row === null) {
                return PosActionResult::refused('payment_method_invalid');
            }

            $lastCash = $row->active && $row->tender_type === PosTenderType::Cash
                && ! $outlet->paymentMethods()->whereKeyNot($row->id)->where('tender_type', PosTenderType::Cash->value)->where('active', true)->exists();

            if ($lastCash && PosShift::query()->where('pos_outlet_id', $outlet->id)->where('status', '!=', PosShiftStatus::Closed->value)->exists()) {
                return PosActionResult::refused('cash_payment_method_in_use');
            }

            $row->delete();

            activity()->performedOn($row)->causedBy($actor)->event('pos.payment_method_removed')
                ->withProperties(['property_id' => $property->id, 'pos_outlet_id' => $outlet->id, 'payment_method_id' => $row->payment_method_id, 'tender_type' => $row->tender_type->value])
                ->log('POS outlet payment method removed');

            return PosActionResult::saved($row);
        });
    }
}
