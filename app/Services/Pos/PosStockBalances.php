<?php

namespace App\Services\Pos;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The on-hand quantity of an ingredient: reads from the materialized `pos_outlet_ingredient_balances` cache for live
 * balances, and falls back to summing the immutable `pos_stock_movements` ledger when a point-in-time `$at` snapshot
 * is requested (such as closing a physical stocktake).
 */
class PosStockBalances
{
    public function onHand(int $outletId, int $ingredientId, ?CarbonInterface $at = null): string
    {
        if ($at === null) {
            $balance = DB::table('pos_outlet_ingredient_balances')
                ->where('pos_outlet_id', $outletId)
                ->where('pos_ingredient_id', $ingredientId)
                ->selectRaw('balance::text as total')
                ->value('total');

            return $balance === null ? '0' : (string) $balance;
        }

        return (string) DB::table('pos_stock_movements')
            ->where('pos_outlet_id', $outletId)
            ->where('pos_ingredient_id', $ingredientId)
            ->where('created_at', '<=', $at)
            ->selectRaw('coalesce(sum(quantity_delta), 0)::text as total')
            ->value('total');
    }

    /**
     * The on-hand quantity of one ingredient summed over every outlet of the property. Used for the moving-average cost.
     */
    public function onHandAcrossOutlets(int $propertyId, int $ingredientId): string
    {
        return (string) DB::table('pos_outlet_ingredient_balances')
            ->where('property_id', $propertyId)
            ->where('pos_ingredient_id', $ingredientId)
            ->selectRaw('coalesce(sum(balance), 0)::text as total')
            ->value('total');
    }

    /**
     * The on-hand quantity of every ingredient at one outlet, keyed by ingredient id.
     *
     * @return array<int, string>
     */
    public function forOutlet(int $outletId): array
    {
        return DB::table('pos_outlet_ingredient_balances')
            ->where('pos_outlet_id', $outletId)
            ->selectRaw('pos_ingredient_id, balance::text as total')
            ->pluck('total', 'pos_ingredient_id')
            ->map(fn (mixed $total): string => (string) $total)
            ->all();
    }
}
