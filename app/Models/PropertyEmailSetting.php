<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PropertyEmailSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who a property's guest emails come from, its reminder switches and its last owner warning. No row means every
 * default. See docs/38-guest-emails/06-sending.md#sender.
 *
 * @property int $id
 * @property int $property_id
 * @property string|null $sender_name Empty means the property's name.
 * @property string|null $reply_to Encrypted. Empty means the property's contact email.
 * @property bool $payment_reminder_enabled
 * @property bool $pre_arrival_enabled
 * @property CarbonImmutable|null $warned_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['sender_name', 'reply_to', 'payment_reminder_enabled', 'pre_arrival_enabled', 'warned_at'])]
class PropertyEmailSetting extends Model
{
    /** @use HasFactory<PropertyEmailSettingFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'reply_to' => 'encrypted',
            'payment_reminder_enabled' => 'boolean',
            'pre_arrival_enabled' => 'boolean',
            'warned_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
