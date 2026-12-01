<?php

namespace App\Actions\Pos;

use App\Enums\PosPurchaseOrderStatus;
use App\Models\PosIngredient;
use App\Models\PosOutlet;
use App\Models\PosPurchaseOrder;
use App\Models\PosPurchaseOrderLine;
use App\Models\PosSupplier;
use App\Models\Property;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Create a draft or ordered back-of-house purchase order with one or more ingredient lines (in purchase units).
 */
class SavePosPurchaseOrder
{
    /**
     * @param  list<array{ingredient_id: int, quantity_ordered: string, unit_cost: string}>  $lines
     */
    public function __invoke(
        User $actor,
        Property $property,
        PosOutlet $outlet,
        PosSupplier $supplier,
        array $lines,
        PosPurchaseOrderStatus $status = PosPurchaseOrderStatus::Ordered,
        ?string $expectedDate = null,
        ?string $note = null,
    ): PosActionResult {
        return DB::transaction(function () use ($actor, $property, $outlet, $supplier, $lines, $status, $expectedDate, $note): PosActionResult {
            if ($outlet->property_id !== $property->id || ! $outlet->pos_enabled) {
                return PosActionResult::refused('outlet_invalid');
            }

            if ($supplier->property_id !== $property->id || ! $supplier->active) {
                return PosActionResult::refused('supplier_invalid');
            }

            if ($lines === []) {
                return PosActionResult::refused('purchase_order_empty');
            }

            if (! in_array($status, [PosPurchaseOrderStatus::Draft, PosPurchaseOrderStatus::Ordered], true)) {
                return PosActionResult::refused('purchase_order_not_editable');
            }

            $ingredientIds = array_values(array_unique(array_map(fn (array $line): int => (int) $line['ingredient_id'], $lines)));

            if (PosIngredient::query()->where('property_id', $property->id)->whereIn('id', $ingredientIds)->count() !== count($ingredientIds)) {
                return PosActionResult::refused('ingredient_invalid');
            }

            $normalized = [];

            foreach ($lines as $line) {
                $qty = (string) $line['quantity_ordered'];
                $cost = (string) $line['unit_cost'];

                if (! is_numeric($qty) || BigDecimal::of($qty)->isLessThanOrEqualTo(0)) {
                    return PosActionResult::refused('quantity_invalid');
                }

                if (! is_numeric($cost) || BigDecimal::of($cost)->isNegative()) {
                    return PosActionResult::refused('cost_invalid');
                }

                $ingredientId = (int) $line['ingredient_id'];
                $normalized[$ingredientId] = [
                    'ingredient_id' => $ingredientId,
                    'quantity_ordered' => BigDecimal::of($qty)->toScale(4, RoundingMode::HalfUp)->__toString(),
                    'unit_cost' => BigDecimal::of($cost)->toScale(4, RoundingMode::HalfUp)->__toString(),
                ];
            }

            Property::query()->whereKey($property->id)->lockForUpdate()->first();
            $nextSeq = PosPurchaseOrder::query()->where('property_id', $property->id)->count() + 1;
            $poNumber = sprintf('PO-%s-%04d', now()->format('Ym'), $nextSeq);

            $order = new PosPurchaseOrder;
            $order->property_id = $property->id;
            $order->pos_outlet_id = $outlet->id;
            $order->pos_supplier_id = $supplier->id;
            $order->po_number = $poNumber;
            $order->status = $status;
            $order->expected_date = $expectedDate !== null && trim($expectedDate) !== '' ? CarbonImmutable::parse(trim($expectedDate)) : null;
            $order->note = $note !== null && trim($note) !== '' ? trim($note) : null;
            $order->created_by_user_id = $actor->id;
            $order->save();

            foreach ($normalized as $row) {
                $lineModel = new PosPurchaseOrderLine;
                $lineModel->pos_purchase_order_id = $order->id;
                $lineModel->pos_ingredient_id = $row['ingredient_id'];
                $lineModel->quantity_ordered = $row['quantity_ordered'];
                $lineModel->unit_cost = $row['unit_cost'];
                $lineModel->quantity_received = '0.0000';
                $lineModel->save();
            }

            activity()->performedOn($order)->causedBy($actor)->event('pos.purchase_order_created')
                ->withProperties([
                    'property_id' => $property->id,
                    'po_number' => $order->po_number,
                    'supplier_id' => $supplier->id,
                    'lines' => count($normalized),
                ])
                ->log('POS purchase order created');

            return PosActionResult::saved($order->load('lines'));
        });
    }
}
