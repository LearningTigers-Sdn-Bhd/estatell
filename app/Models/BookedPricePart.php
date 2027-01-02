<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\BookedPricePartFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One part of the price of a booked night or tour, kept as it was when booked: `amount` of `of_amount` is charged on the
 * part's own item. `of_amount` is the price less its inclusions, so a price changed later keeps the proportion. The name
 * and the item are copied, because later package edits must not change a booking.
 *
 * @property int $id
 * @property int|null $unit_night_id
 * @property int|null $facility_booking_id
 * @property int|null $rate_plan_part_id Null once the part is removed from the package.
 * @property int $charge_item_id
 * @property string $name
 * @property string $amount
 * @property string $of_amount
 * @property int $position
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['rate_plan_part_id', 'charge_item_id', 'name', 'amount', 'of_amount', 'position'])]
class BookedPricePart extends Model
{
    /** @use HasFactory<BookedPricePartFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'of_amount' => 'decimal:2',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<UnitNight, $this>
     */
    public function unitNight(): BelongsTo
    {
        return $this->belongsTo(UnitNight::class);
    }

    /**
     * @return BelongsTo<FacilityBooking, $this>
     */
    public function facilityBooking(): BelongsTo
    {
        return $this->belongsTo(FacilityBooking::class);
    }

    /**
     * @return BelongsTo<ChargeItem, $this>
     */
    public function chargeItem(): BelongsTo
    {
        return $this->belongsTo(ChargeItem::class);
    }
}
