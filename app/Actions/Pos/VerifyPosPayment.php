<?php

namespace App\Actions\Pos;

use App\Enums\PosReconciliationStatus;
use App\Models\PosOrderPayment;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Marks a pending-verification POS payment (such as an offline static DuitNow QR transfer or a bypassed dynamic QR)
 * as verified during finance reconciliation, optionally recording a bank/gateway reference.
 */
class VerifyPosPayment
{
    public function __invoke(User $actor, Property $property, PosOrderPayment $payment, ?string $reference = null): PosActionResult
    {
        return DB::transaction(function () use ($actor, $property, $payment, $reference): PosActionResult {
            $locked = PosOrderPayment::query()
                ->where('property_id', $property->id)
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                return PosActionResult::refused('payment_invalid');
            }

            if ($locked->reconciliation_status === PosReconciliationStatus::Verified) {
                return PosActionResult::replayed($locked);
            }

            $trimmed = $reference === null ? null : trim($reference);

            $locked->forceFill([
                'reconciliation_status' => PosReconciliationStatus::Verified,
                'reference' => $trimmed !== null && $trimmed !== '' ? $trimmed : $locked->reference,
            ])->save();

            activity()->performedOn($locked)->causedBy($actor)->event('pos.payment_verified')
                ->withProperties([
                    'property_id' => $property->id,
                    'pos_order_id' => $locked->pos_order_id,
                    'amount' => $locked->amount,
                    'reference' => $locked->reference,
                ])
                ->log('POS payment verified');

            return PosActionResult::saved($locked);
        });
    }
}
