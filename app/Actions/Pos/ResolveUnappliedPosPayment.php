<?php

namespace App\Actions\Pos;

use App\Enums\PosDynamicQrStatus;
use App\Enums\PosOnlinePaymentStatus;
use App\Models\PosDynamicQr;
use App\Models\PosOnlinePayment;
use App\Models\Property;
use App\Models\User;
use App\Services\Pos\UnappliedPosPayments;
use Illuminate\Support\Facades\DB;

/**
 * Take money no bill used off the Finance list once staff dealt with it outside estatell (usually a refund from the Curlec
 * dashboard). A note says what was done (`note_required`). It moves no money. A refusal writes nothing.
 */
class ResolveUnappliedPosPayment
{
    public function __construct(private UnappliedPosPayments $unapplied) {}

    public function __invoke(User $actor, Property $property, string $type, int $id, string $note): PosActionResult
    {
        return DB::transaction(function () use ($actor, $property, $type, $id, $note): PosActionResult {
            if (trim($note) === '') {
                return PosActionResult::refused('note_required');
            }

            $model = $type === 'online' ? PosOnlinePayment::query() : PosDynamicQr::query();
            $payment = $model->where('property_id', $property->id)->whereKey($id)->lockForUpdate()->first();
            $listed = array_any($this->unapplied->for($property), fn (array $row): bool => $row['type'] === $type && $row['id'] === $id);

            if ($payment === null || ! $listed) {
                return PosActionResult::refused('payment_invalid');
            }

            $payment->forceFill(['status' => $type === 'online' ? PosOnlinePaymentStatus::Resolved : PosDynamicQrStatus::Resolved])->save();

            activity()->performedOn($payment)->causedBy($actor)->event('pos.unapplied_payment_resolved')
                ->withProperties(['property_id' => $property->id, 'pos_order_id' => $payment->pos_order_id, 'amount' => $payment->amount, 'note' => trim($note)])
                ->log('POS unapplied payment marked handled');

            return PosActionResult::saved($payment);
        });
    }
}
