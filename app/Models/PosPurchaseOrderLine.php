<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PosPurchaseOrderLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One ingredient line on a POS purchase order, expressed in the ingredient's purchase unit.
 *
 * @property int $id
 * @property int $pos_purchase_order_id
 * @property int $pos_ingredient_id
 * @property string $quantity_ordered
 * @property string $unit_cost
 * @property string $quantity_received
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class PosPurchaseOrderLine extends Model
{
    /** @use HasFactory<PosPurchaseOrderLineFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity_ordered' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'quantity_received' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<PosPurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PosPurchaseOrder::class, 'pos_purchase_order_id');
    }

    /**
     * @return BelongsTo<PosIngredient, $this>
     */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(PosIngredient::class, 'pos_ingredient_id');
    }
}
