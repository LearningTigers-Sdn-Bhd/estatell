<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\UnitOwnerKind;
use App\Enums\UnitOwnerLinkStatus;
use Carbon\CarbonImmutable;
use Database\Factories\UnitOwnerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The person or company that owns one or more units (rooms) at a property. Not the staff Owner role.
 * See docs/36-unit-owners/01-overview.md.
 *
 * @property int $id
 * @property int $property_id
 * @property UnitOwnerKind $kind
 * @property string $name
 * @property string|null $identity_number
 * @property Gender|null $gender
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address
 * @property string|null $registration_number
 * @property string|null $pic_name
 * @property string|null $pic_identity_number
 * @property Gender|null $pic_gender
 * @property string|null $pic_phone
 * @property string|null $pic_email
 * @property string|null $notes
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'kind', 'name', 'identity_number', 'gender', 'phone', 'email', 'address', 'registration_number', 'pic_name', 'pic_identity_number', 'pic_gender', 'pic_phone', 'pic_email', 'notes', 'archived_at'])]
class UnitOwner extends Model
{
    /** @use HasFactory<UnitOwnerFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => UnitOwnerKind::class,
            'gender' => Gender::class,
            'pic_gender' => Gender::class,
            'archived_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return HasMany<RoomOwnerContract, $this> */
    public function contracts(): HasMany
    {
        return $this->hasMany(RoomOwnerContract::class);
    }

    /** @return HasMany<UnitOwnerUser, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(UnitOwnerUser::class);
    }

    /**
     * The one Pending or Active portal login link, when there is one.
     *
     * @return HasOne<UnitOwnerUser, $this>
     */
    public function openLink(): HasOne
    {
        return $this->hasOne(UnitOwnerUser::class)->whereIn('status', [UnitOwnerLinkStatus::Pending->value, UnitOwnerLinkStatus::Active->value]);
    }

    /** @return HasOne<UnitOwnerBankAccount, $this> */
    public function bankAccount(): HasOne
    {
        return $this->hasOne(UnitOwnerBankAccount::class);
    }

    /**
     * @param  Builder<UnitOwner>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }
}
