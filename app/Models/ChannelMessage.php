<?php

namespace App\Models;

use App\Enums\ChannelMessageSender;
use Carbon\CarbonImmutable;
use Database\Factories\ChannelMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message of an OTA guest chat. See docs/21-channels/10-guest-messages.md.
 *
 * @property int $id
 * @property int $channel_message_thread_id
 * @property string $external_message_id
 * @property ChannelMessageSender $sender
 * @property string|null $body Encrypted. Cleared by the 90-day text purge.
 * @property int $attachment_count
 * @property int|null $sent_by_user_id The staff member who replied from estatell
 * @property CarbonImmutable $sent_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['channel_message_thread_id', 'external_message_id', 'sender', 'body', 'attachment_count', 'sent_by_user_id', 'sent_at'])]
class ChannelMessage extends Model
{
    /** @use HasFactory<ChannelMessageFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'sender' => ChannelMessageSender::class,
            'body' => 'encrypted',
            'attachment_count' => 'integer',
            'sent_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<ChannelMessageThread, $this>
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(ChannelMessageThread::class, 'channel_message_thread_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_user_id');
    }
}
