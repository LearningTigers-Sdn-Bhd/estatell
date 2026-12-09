<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\DailyRoomTypeStatisticFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The rooms or beds of one room type on sale and sold on one closed business date, written once by the night audit
 * beside `DailyStatistic`. See docs/20-night-audit/05-statistics.md.
 *
 * @property int $id
 * @property int $property_id
 * @property CarbonImmutable $business_date
 * @property int $room_type_id
 * @property int $available
 * @property int $sold
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['business_date', 'room_type_id', 'available', 'sold'])]
class DailyRoomTypeStatistic extends Model
{
    /** @use HasFactory<DailyRoomTypeStatisticFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'business_date' => 'date',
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
     * @return BelongsTo<RoomType, $this>
     */
    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }
}
