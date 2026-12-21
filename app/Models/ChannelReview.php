<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ChannelReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One OTA guest review (Booking.com, Expedia) read from the channel manager, with the hotel's reply.
 * See docs/21-channels/11-reviews.md.
 *
 * @property int $id
 * @property int $property_id
 * @property int $channel_property_id
 * @property string $external_review_id
 * @property string $ota The OTA as the channel manager names it, such as `BookingCom`
 * @property string|null $ota_reservation_code
 * @property int|null $reservation_id
 * @property string|null $guest_name
 * @property string|null $overall_score `0.0` to `10.0`
 * @property string|null $content
 * @property string|null $reply
 * @property CarbonImmutable|null $replied_at
 * @property int|null $replied_by_user_id
 * @property string|null $reply_error
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable|null $expires_at The last moment the OTA takes a reply
 * @property array<string, mixed> $payload The raw provider review
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'channel_property_id', 'external_review_id', 'ota', 'ota_reservation_code', 'reservation_id', 'guest_name', 'overall_score', 'content', 'reply', 'replied_at', 'replied_by_user_id', 'reply_error', 'received_at', 'expires_at', 'payload'])]
class ChannelReview extends Model
{
    /** @use HasFactory<ChannelReviewFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'overall_score' => 'decimal:1',
            'replied_at' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'payload' => 'array',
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
     * @return BelongsTo<User, $this>
     */
    public function repliedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replied_by_user_id');
    }
}
