<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\RatePlanPartFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One part of a package's price that is charged on its own item, with that item's taxes: a tour run by another company, a
 * guide or a park fee. What the parts leave is the hotel's own part. See docs/09-packages/06-price-parts.md.
 *
 * @property int $id
 * @property int $rate_plan_id
 * @property int $charge_item_id
 * @property string $name Printed on the folio and the invoice.
 * @property string $single_supplement_amount What the part takes of the plan's flat single supplement.
 * @property int $position
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['charge_item_id', 'name', 'single_supplement_amount', 'position'])]
class RatePlanPart extends Model
{
    /** @use HasFactory<RatePlanPartFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'single_supplement_amount' => 'decimal:2',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<RatePlan, $this>
     */
    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }

    /**
     * @return BelongsTo<ChargeItem, $this>
     */
    public function chargeItem(): BelongsTo
    {
        return $this->belongsTo(ChargeItem::class);
    }
}
