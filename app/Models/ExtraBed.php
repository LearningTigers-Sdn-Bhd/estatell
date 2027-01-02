<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ExtraBedFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A type of extra bed a property owns (Extra bed, Extra mattress) and how many. Its price, taxes and code are its own
 * charge item. Never deleted; turned off instead. See docs/39-extra-beds/01-overview.md.
 *
 * @property int $id
 * @property int $property_id
 * @property string $name
 * @property int $quantity How many the property owns.
 * @property int $charge_item_id
 * @property bool $active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'quantity', 'active'])]
class ExtraBed extends Model
{
    /** @use HasFactory<ExtraBedFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<ChargeItem, $this> */
    public function chargeItem(): BelongsTo
    {
        return $this->belongsTo(ChargeItem::class);
    }

    /** @return HasMany<UnitExtraBed, $this> */
    public function unitExtraBeds(): HasMany
    {
        return $this->hasMany(UnitExtraBed::class);
    }

    /** @param Builder<ExtraBed> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    /** @param Builder<ExtraBed> $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('id');
    }
}
