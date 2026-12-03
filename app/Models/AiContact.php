<?php

namespace App\Models;

use App\Enums\AiChannel;
use Carbon\CarbonImmutable;
use Database\Factories\AiContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The person behind one chat API chat, grouping its threads. See docs/35-ai-assistant/06-contacts.md.
 *
 * @property int $id
 * @property int $property_id
 * @property AiChannel $channel
 * @property string $external_ref_hash The same hash the threads use.
 * @property string|null $name The latest name n8n sent. Cleared by the 90-day text purge.
 * @property string|null $phone The latest WhatsApp number (`+60123456789`), encrypted. Cleared by the 90-day text purge.
 * @property int|null $guest_id Set only when staff link the contact to a guest.
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'channel', 'external_ref_hash', 'name', 'phone', 'guest_id', 'first_seen_at', 'last_seen_at'])]
class AiContact extends Model
{
    /** @use HasFactory<AiContactFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => AiChannel::class,
            'phone' => 'encrypted',
            'first_seen_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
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
     * @return BelongsTo<Guest, $this>
     */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    /**
     * @return HasMany<AiThread, $this>
     */
    public function threads(): HasMany
    {
        return $this->hasMany(AiThread::class);
    }
}
