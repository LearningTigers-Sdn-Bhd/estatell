<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PackagePricePartAmountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one part takes of one package price row: of the row's price, or of a child's price when an age group is set.
 *
 * @property int $id
 * @property int $package_price_id
 * @property int $rate_plan_part_id
 * @property int|null $property_age_group_id Null for the row's own price (an adult, a bed or a room).
 * @property string $amount
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['rate_plan_part_id', 'property_age_group_id', 'amount'])]
class PackagePricePartAmount extends Model
{
    /** @use HasFactory<PackagePricePartAmountFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<PackagePrice, $this>
     */
    public function packagePrice(): BelongsTo
    {
        return $this->belongsTo(PackagePrice::class);
    }

    /**
     * @return BelongsTo<RatePlanPart, $this>
     */
    public function part(): BelongsTo
    {
        return $this->belongsTo(RatePlanPart::class, 'rate_plan_part_id');
    }
}
