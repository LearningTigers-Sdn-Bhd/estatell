<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ArAllocationShareFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The part of one property in an allocation to the AR invoice of an agent trip. The shares of an allocation add up to its
 * amount. Never edited: a share counts only while its allocation is active. An allocation without shares belongs to
 * the property of its payment. See docs/15-city-ledger/03-ar-payments.md.
 *
 * @property int $id
 * @property int $ar_allocation_id
 * @property int $property_id
 * @property string $amount
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['ar_allocation_id', 'property_id', 'amount'])]
class ArAllocationShare extends Model
{
    /** @use HasFactory<ArAllocationShareFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<ArAllocation, $this> */
    public function allocation(): BelongsTo
    {
        return $this->belongsTo(ArAllocation::class, 'ar_allocation_id');
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
