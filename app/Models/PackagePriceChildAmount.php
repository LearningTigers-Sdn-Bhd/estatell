<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PackagePriceChildAmountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The stay price of a child of one age group on one package price row. It wins over the plan's child price.
 *
 * @property int $id
 * @property int $package_price_id
 * @property int $property_age_group_id
 * @property string $amount
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_age_group_id', 'amount'])]
class PackagePriceChildAmount extends Model
{
    /** @use HasFactory<PackagePriceChildAmountFactory> */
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
     * @return BelongsTo<PropertyAgeGroup, $this>
     */
    public function ageGroup(): BelongsTo
    {
        return $this->belongsTo(PropertyAgeGroup::class, 'property_age_group_id');
    }
}
