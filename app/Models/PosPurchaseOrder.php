<?php

namespace App\Models;

use App\Enums\PosPurchaseOrderStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PosPurchaseOrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One back-of-house purchase order raised against a supplier for an outlet. Receiving it posts a `PurchaseReceive`
 * stock movement per line via `ReceiveStockPurchase` (updating moving-average ingredient cost and cached balances).
 *
 * @property int $id
 * @property int $property_id
 * @property int $pos_outlet_id
 * @property int $pos_supplier_id
 * @property string $po_number
 * @property PosPurchaseOrderStatus $status
 * @property CarbonImmutable|null $expected_date
 * @property string|null $note
 * @property int $created_by_user_id
 * @property int|null $received_by_user_id
 * @property CarbonImmutable|null $received_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class PosPurchaseOrder extends Model
{
    /** @use HasFactory<PosPurchaseOrderFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PosPurchaseOrderStatus::class,
            'expected_date' => 'date',
            'received_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<PosOutlet, $this>
     */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(PosOutlet::class, 'pos_outlet_id');
    }

    /**
     * @return BelongsTo<PosSupplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(PosSupplier::class, 'pos_supplier_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_user_id');
    }

    /**
     * @return HasMany<PosPurchaseOrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PosPurchaseOrderLine::class, 'pos_purchase_order_id');
    }
}
