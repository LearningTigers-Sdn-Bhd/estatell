<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\RatePlanPackageLegFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stay of a package's suggested itinerary, in `leg_order`: the selling lodge itself (`leg_property_id` is the
 * plan's property), a partner lodge of the same group (booked on its complimentary `partner_rate_plan_id`), or a
 * third-party hotel (`leg_property_id` null, `third_party_name` set). See docs/09-packages/04-cross-property-packages.md.
 *
 * @property int $id
 * @property int $property_id
 * @property int $rate_plan_id
 * @property int $leg_order
 * @property int|null $leg_property_id
 * @property int|null $partner_rate_plan_id
 * @property int $default_nights
 * @property string|null $third_party_name
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['leg_order', 'leg_property_id', 'partner_rate_plan_id', 'default_nights', 'third_party_name'])]
class RatePlanPackageLeg extends Model
{
    /** @use HasFactory<RatePlanPackageLegFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'leg_order' => 'integer',
            'default_nights' => 'integer',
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
     * @return BelongsTo<Property, $this>
     */
    public function legProperty(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'leg_property_id');
    }

    /**
     * @return BelongsTo<RatePlan, $this>
     */
    public function partnerRatePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class, 'partner_rate_plan_id');
    }
}
