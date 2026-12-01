<?php

namespace App\Actions\Pos;

use App\Enums\PosPurchaseOrderStatus;
use App\Models\PosPurchaseOrder;
use App\Models\Property;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Receives a draft or ordered purchase order (GRN): atomically posts each line through `ReceiveStockPurchase` (so
 * moving-average ingredient cost and cached outlet balances update consistently) and marks the PO Received.
 */
class ReceivePosPurchaseOrder
{
    public function __construct(private ReceiveStockPurchase $receiveStockPurchase) {}

    /**
     * @param  array<int, array{quantity_received?: string|null, unit_cost?: string|null}>  $overrides  Keyed by `pos_purchase_order_lines.id`.
     */
    public function __invoke(User $actor, Property $property, PosPurchaseOrder $order, array $overrides = []): PosActionResult
    {
        try {
            return DB::transaction(function () use ($actor, $property, $order, $overrides): PosActionResult {
                $locked = PosPurchaseOrder::query()
                    ->where('property_id', $property->id)
                    ->whereKey($order->id)
                    ->lockForUpdate()
                    ->with(['outlet', 'lines.ingredient'])
                    ->first();

                if ($locked === null) {
                    return PosActionResult::refused('purchase_order_invalid');
                }

                if ($locked->status === PosPurchaseOrderStatus::Received) {
                    return PosActionResult::replayed($locked);
                }

                if (! in_array($locked->status, [PosPurchaseOrderStatus::Draft, PosPurchaseOrderStatus::Ordered], true)) {
                    return PosActionResult::refused('purchase_order_not_receivable');
                }

                $receivedAny = false;

                foreach ($locked->lines as $line) {
                    $override = $overrides[$line->id] ?? [];
                    $qty = isset($override['quantity_received']) && $override['quantity_received'] !== ''
                        ? (string) $override['quantity_received']
                        : (string) $line->quantity_ordered;
                    $cost = isset($override['unit_cost']) && $override['unit_cost'] !== ''
                        ? (string) $override['unit_cost']
                        : (string) $line->unit_cost;

                    if (! is_numeric($qty) || BigDecimal::of($qty)->isNegative()) {
                        throw new PosRefusedException('quantity_invalid');
                    }

                    if (! is_numeric($cost) || BigDecimal::of($cost)->isNegative()) {
                        throw new PosRefusedException('cost_invalid');
                    }

                    $qtyDec = BigDecimal::of($qty)->toScale(4, RoundingMode::HalfUp);
                    $costDec = BigDecimal::of($cost)->toScale(4, RoundingMode::HalfUp);

                    $line->forceFill([
                        'quantity_received' => $qtyDec->__toString(),
                        'unit_cost' => $costDec->__toString(),
                    ])->save();

                    if ($qtyDec->isZero()) {
                        continue;
                    }

                    $result = ($this->receiveStockPurchase)(
                        $actor,
                        $property,
                        $locked->outlet,
                        $line->ingredient,
                        $qtyDec->__toString(),
                        $costDec->__toString(),
                        'pos_purchase_order',
                        $locked->id,
                    );

                    if ($result->isRefused()) {
                        throw new PosRefusedException((string) $result->refusal);
                    }

                    $receivedAny = true;
                }

                if (! $receivedAny) {
                    throw new PosRefusedException('quantity_invalid');
                }

                $locked->forceFill([
                    'status' => PosPurchaseOrderStatus::Received,
                    'received_by_user_id' => $actor->id,
                    'received_at' => now(),
                ])->save();

                activity()->performedOn($locked)->causedBy($actor)->event('pos.purchase_order_received')
                    ->withProperties([
                        'property_id' => $property->id,
                        'po_number' => $locked->po_number,
                        'pos_outlet_id' => $locked->pos_outlet_id,
                    ])
                    ->log('POS purchase order received');

                return PosActionResult::saved($locked->refresh());
            });
        } catch (PosRefusedException $refused) {
            return PosActionResult::refused($refused->refusal);
        }
    }
}
