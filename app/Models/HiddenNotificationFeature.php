<?php

namespace App\Models;

use App\Enums\NotificationFeature;
use Carbon\CarbonImmutable;
use Database\Factories\HiddenNotificationFeatureFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A feature the user hides from their in-app notification list, at every property. Saved as hidden, so a new feature
 * shows by itself. See docs/04-notifications/05-in-app-notifications.md#feature-filter.
 *
 * @property int $id
 * @property int $user_id
 * @property NotificationFeature $feature
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['feature'])]
class HiddenNotificationFeature extends Model
{
    /** @use HasFactory<HiddenNotificationFeatureFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'feature' => NotificationFeature::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
