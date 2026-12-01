<?php

namespace App\Actions\Pos;

use App\Enums\PosPurchaseOrderStatus;
use App\Models\PosPurchaseOrder;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cancels a draft or ordered purchase order before goods are received.
 */
class CancelPosPurchaseOrder
{
    public function __invoke(User $actor, Property $property, PosPurchaseOrder $order): PosActionResult
    {
        return DB::transaction(function () use ($actor, $property, $order): PosActionResult {
            $locked = PosPurchaseOrder::query()
                ->where('property_id', $property->id)
                ->whereKey($order->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                return PosActionResult::refused('purchase_order_invalid');
            }

            if ($locked->status === PosPurchaseOrderStatus::Cancelled) {
                return PosActionResult::replayed($locked);
            }

            if (! in_array($locked->status, [PosPurchaseOrderStatus::Draft, PosPurchaseOrderStatus::Ordered], true)) {
                return PosActionResult::refused('purchase_order_not_editable');
            }

            $locked->forceFill(['status' => PosPurchaseOrderStatus::Cancelled])->save();

            activity()->performedOn($locked)->causedBy($actor)->event('pos.purchase_order_cancelled')
                ->withProperties(['property_id' => $property->id, 'po_number' => $locked->po_number])
                ->log('POS purchase order cancelled');

            return PosActionResult::saved($locked);
        });
    }
}
