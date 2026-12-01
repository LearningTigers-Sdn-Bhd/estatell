<?php

namespace App\Models;

use App\Enums\PosPromotionKind;
use Carbon\CarbonImmutable;
use Database\Factories\PosPromotionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Automated POS promotion rule: Happy Hour time-based discount, BOGO/bundle rule, spend-threshold discount,
 * or alphanumeric promo/coupon code. Evaluated deterministically by `PosPromotionEvaluator` during `RecalculatePosOrder`.
 *
 * @property int $id
 * @property int $property_id
 * @property int|null $pos_outlet_id
 * @property string $name
 * @property PosPromotionKind $kind
 * @property string|null $code
 * @property string $discount_type
 * @property string $discount_value
 * @property string|null $min_spend
 * @property int|null $buy_quantity
 * @property int|null $get_quantity
 * @property string $target_type
 * @property list<int>|null $target_ids
 * @property list<int>|null $days_of_week
 * @property string|null $start_time
 * @property string|null $end_time
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property int|null $usage_limit
 * @property int $usage_count
 * @property int $priority
 * @property bool $active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'pos_outlet_id', 'name', 'kind', 'code', 'discount_type', 'discount_value', 'min_spend',
    'buy_quantity', 'get_quantity', 'target_type', 'target_ids', 'days_of_week', 'start_time', 'end_time',
    'starts_at', 'ends_at', 'usage_limit', 'priority', 'active',
])]
class PosPromotion extends Model
{
    /** @use HasFactory<PosPromotionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PosPromotionKind::class,
            'discount_value' => 'decimal:2',
            'min_spend' => 'decimal:2',
            'target_ids' => 'array',
            'days_of_week' => 'array',
            'starts_at' => 'date',
            'ends_at' => 'date',
            'active' => 'boolean',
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
}
