<?php

namespace App\Models;

use Database\Factories\ConciergeQuoteRoomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One room of an AI quote link: its room type, party and price. A quote has rooms 1, 2, ... on one rate plan.
 * See docs/35-ai-assistant/03-places-and-routes.md#room-sets.
 *
 * @property int $id
 * @property int $concierge_quote_id
 * @property int $position
 * @property int $room_type_id
 * @property int $adults
 * @property string $line_total
 * @property-read ConciergeQuote $quote
 * @property-read RoomType $roomType
 * @property-read Collection<int, ConciergeQuoteChild> $children
 */
#[Fillable(['position', 'room_type_id', 'adults', 'line_total'])]
class ConciergeQuoteRoom extends Model
{
    /** @use HasFactory<ConciergeQuoteRoomFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'adults' => 'integer',
            'line_total' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<ConciergeQuote, $this> */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(ConciergeQuote::class, 'concierge_quote_id');
    }

    /** @return BelongsTo<RoomType, $this> */
    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    /** @return HasMany<ConciergeQuoteChild, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(ConciergeQuoteChild::class)->orderBy('id');
    }
}
