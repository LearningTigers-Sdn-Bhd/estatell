<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PackagePriceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The price of the whole stay of a package for one room type, for guests who arrive from `arrival_from` to `arrival_to`,
 * and, when `min_pax` or `max_pax` is set, for bookings of that many paying guests.
 *
 * @property int $id
 * @property int $rate_plan_id
 * @property int|null $room_type_id Null on a day package (a tour has no room type).
 * @property CarbonImmutable $arrival_from
 * @property CarbonImmutable $arrival_to
 * @property int|null $min_pax Fewest paying guests of the booking this row is for; null is no lower limit
 * @property int|null $max_pax Most paying guests of the booking this row is for; null is no upper limit
 * @property int|null $min_guests Fewest paying guests in one room for this price (a family room for 3); null is no minimum
 * @property string $amount
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['room_type_id', 'arrival_from', 'arrival_to', 'min_pax', 'max_pax', 'min_guests', 'amount'])]
class PackagePrice extends Model
{
    /** @use HasFactory<PackagePriceFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'arrival_from' => 'date',
            'arrival_to' => 'date',
            'min_pax' => 'integer',
            'max_pax' => 'integer',
            'min_guests' => 'integer',
            'amount' => 'decimal:2',
        ];
    }

    /**
     * The rows of a plan and room type whose arrival period holds the arrival, for any number of guests. A day package
     * (a tour, priced with an unsaved room type) has rows with no room type.
     *
     * @param  Builder<PackagePrice>  $query
     */
    public function scopeForStay(Builder $query, RatePlan $ratePlan, RoomType $roomType, CarbonImmutable $arrival): void
    {
        $query->where('rate_plan_id', $ratePlan->id)
            ->where('room_type_id', $roomType->exists ? $roomType->id : null)
            ->where('arrival_from', '<=', $arrival->toDateString())
            ->where('arrival_to', '>=', $arrival->toDateString());
    }

    /**
     * @return BelongsTo<RatePlan, $this>
     */
    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }

    /**
     * @return BelongsTo<RoomType, $this>
     */
    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    /**
     * @return HasMany<PackagePriceChildAmount, $this>
     */
    public function childAmounts(): HasMany
    {
        return $this->hasMany(PackagePriceChildAmount::class);
    }

    /**
     * @return HasMany<PackagePricePartAmount, $this>
     */
    public function partAmounts(): HasMany
    {
        return $this->hasMany(PackagePricePartAmount::class);
    }
}
