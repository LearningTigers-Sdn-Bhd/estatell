<?php

namespace App\Actions\Pos;

use App\Enums\PosStockMovementKind;
use App\Models\PosStockMovement;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Writes one immutable `pos_stock_movements` ledger row and atomically applies its delta to the materialized
 * `pos_outlet_ingredient_balances` cache inside the current transaction so on-hand reads stay O(1) without drift.
 */
class RecordPosStockMovement
{
    public function __invoke(
        int $propertyId,
        int $outletId,
        int $ingredientId,
        PosStockMovementKind $kind,
        string $quantityDelta,
        string $unitCost,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $reason = null,
        ?int $actedByUserId = null,
        ?CarbonInterface $createdAt = null,
    ): PosStockMovement {
        $moment = $createdAt ?? now();

        $movement = PosStockMovement::query()->create([
            'property_id' => $propertyId,
            'pos_outlet_id' => $outletId,
            'pos_ingredient_id' => $ingredientId,
            'kind' => $kind,
            'quantity_delta' => $quantityDelta,
            'unit_cost' => $unitCost,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'reason' => $reason,
            'acted_by_user_id' => $actedByUserId,
            'created_at' => $moment,
        ]);

        DB::statement(
            'insert into pos_outlet_ingredient_balances (property_id, pos_outlet_id, pos_ingredient_id, balance, updated_at)
             values (?, ?, ?, ?, ?)
             on conflict (pos_outlet_id, pos_ingredient_id)
             do update set balance = pos_outlet_ingredient_balances.balance + excluded.balance, updated_at = excluded.updated_at',
            [$propertyId, $outletId, $ingredientId, $quantityDelta, $moment],
        );

        return $movement;
    }
}
