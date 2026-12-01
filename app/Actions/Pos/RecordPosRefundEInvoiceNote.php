<?php

namespace App\Actions\Pos;

use App\Models\PosOrder;
use App\Models\Property;
use App\Models\User;
use App\Services\Pos\PosRefundsNeedingEInvoiceNote;
use Illuminate\Support\Facades\DB;

/**
 * Record the number of the refund note staff issued for a POS refund of a filed sale, which takes it off the Finance list.
 * It sends nothing to LHDN. A refund not on the list is refused (`order_invalid`), and the number is required
 * (`note_required`). A refusal writes nothing.
 */
class RecordPosRefundEInvoiceNote
{
    public function __construct(private PosRefundsNeedingEInvoiceNote $needing) {}

    public function __invoke(User $actor, Property $property, int $refundId, string $noteNumber): PosActionResult
    {
        return DB::transaction(function () use ($actor, $property, $refundId, $noteNumber): PosActionResult {
            if (trim($noteNumber) === '') {
                return PosActionResult::refused('note_required');
            }

            $refund = PosOrder::query()->where('property_id', $property->id)->lockForUpdate()->find($refundId);

            if ($refund === null || ! array_any($this->needing->for($property, $refund->refund_for_order_id), fn (array $row): bool => $row['refundId'] === $refund->id)) {
                return PosActionResult::refused('order_invalid');
            }

            $refund->forceFill(['e_invoice_note_number' => trim($noteNumber), 'e_invoice_note_recorded_at' => now()])->save();

            activity()->performedOn($refund)->causedBy($actor)->event('pos.refund_einvoice_note_recorded')
                ->withProperties(['property_id' => $property->id, 'refund_for_order_id' => $refund->refund_for_order_id, 'note_number' => trim($noteNumber)])
                ->log('POS refund e-invoice note recorded');

            return PosActionResult::saved($refund);
        });
    }
}
