<?php

namespace Database\Factories;

use App\Models\PosIngredient;
use App\Models\PosPurchaseOrder;
use App\Models\PosPurchaseOrderLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PosPurchaseOrderLine>
 */
class PosPurchaseOrderLineFactory extends Factory
{
    public function definition(): array
    {
        return [
            'pos_purchase_order_id' => PosPurchaseOrder::factory(),
            'pos_ingredient_id' => PosIngredient::factory(),
            'quantity_ordered' => '5.0000',
            'unit_cost' => '18.0000',
            'quantity_received' => '0.0000',
        ];
    }
}
