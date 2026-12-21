<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ChannelManagerPriceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The price of Channel Manager only from a start date: the platform default (no property) or one property's own. A
 * change adds a row; rows are never edited. See docs/30-commission-fees/07-channel-manager-only-price.md.
 *
 * @property int $id
 * @property int|null $property_id
 * @property CarbonImmutable $effective_from
 * @property string $monthly_fee
 * @property int|null $included_rooms Rooms the monthly fee covers. Null: every room.
 * @property string $extra_room_fee Each room above `included_rooms`, a month.
 * @property string $booking_percent Share of each OTA booking's amount.
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'effective_from', 'monthly_fee', 'included_rooms', 'extra_room_fee', 'booking_percent', 'created_by'])]
class ChannelManagerPrice extends Model
{
    /** @use HasFactory<ChannelManagerPriceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effective_from' => 'immutable_date',
            'monthly_fee' => 'decimal:2',
            'included_rooms' => 'integer',
            'extra_room_fee' => 'decimal:2',
            'booking_percent' => 'decimal:2',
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
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The platform default prices.
     *
     * @param  Builder<self>  $query
     */
    public function scopePlatform(Builder $query): void
    {
        $query->whereNull('property_id');
    }
}
