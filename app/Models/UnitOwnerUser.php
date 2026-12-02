<?php

namespace App\Models;

use App\Enums\UnitOwnerLinkStatus;
use Carbon\CarbonImmutable;
use Database\Factories\UnitOwnerUserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The link between a unit owner login (a user) and one unit owner at one property.
 * See docs/36-unit-owners/02-data-model.md.
 *
 * @property int $id
 * @property int $property_id
 * @property int $unit_owner_id
 * @property int $user_id
 * @property UnitOwnerLinkStatus $status
 * @property int|null $invited_by
 * @property CarbonImmutable|null $last_sent_at
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'unit_owner_id', 'user_id', 'status', 'invited_by', 'last_sent_at', 'accepted_at', 'revoked_at'])]
class UnitOwnerUser extends Model
{
    /** @use HasFactory<UnitOwnerUserFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => UnitOwnerLinkStatus::class,
            'last_sent_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<UnitOwner, $this> */
    public function unitOwner(): BelongsTo
    {
        return $this->belongsTo(UnitOwner::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Pending or Active links.
     *
     * @param  Builder<UnitOwnerUser>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [UnitOwnerLinkStatus::Pending->value, UnitOwnerLinkStatus::Active->value]);
    }
}
