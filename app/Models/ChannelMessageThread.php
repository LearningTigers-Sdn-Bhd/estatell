<?php

namespace App\Models;

use App\Enums\ChannelMessageSender;
use Carbon\CarbonImmutable;
use Database\Factories\ChannelMessageThreadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One OTA guest chat (Booking.com, Expedia) read from the channel manager. See docs/21-channels/10-guest-messages.md.
 *
 * @property int $id
 * @property int $property_id
 * @property int $channel_property_id
 * @property string $external_thread_id
 * @property string|null $external_booking_id
 * @property int|null $reservation_id
 * @property string $provider The OTA as the channel manager names it, such as `BookingCom`
 * @property string|null $guest_name Encrypted. Cleared by the 90-day text purge.
 * @property bool $is_closed
 * @property ChannelMessageSender|null $last_sender
 * @property CarbonImmutable|null $last_message_at
 * @property int $message_count
 * @property CarbonImmutable|null $text_purged_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'channel_property_id', 'external_thread_id', 'external_booking_id', 'reservation_id', 'provider', 'guest_name', 'is_closed', 'last_sender', 'last_message_at', 'message_count', 'text_purged_at'])]
class ChannelMessageThread extends Model
{
    /** @use HasFactory<ChannelMessageThreadFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'guest_name' => 'encrypted',
            'is_closed' => 'boolean',
            'last_sender' => ChannelMessageSender::class,
            'last_message_at' => 'immutable_datetime',
            'message_count' => 'integer',
            'text_purged_at' => 'immutable_datetime',
        ];
    }

    /**
     * Threads whose last message is the guest's and that are still open: the hotel has not answered yet.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWaitingForReply(Builder $query): void
    {
        $query->where('is_closed', false)->where('last_sender', ChannelMessageSender::Guest);
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<ChannelProperty, $this>
     */
    public function channelProperty(): BelongsTo
    {
        return $this->belongsTo(ChannelProperty::class);
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return HasMany<ChannelMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ChannelMessage::class);
    }

    /**
     * @return HasOne<ChannelMessage, $this>
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(ChannelMessage::class)->latestOfMany('sent_at');
    }
}
