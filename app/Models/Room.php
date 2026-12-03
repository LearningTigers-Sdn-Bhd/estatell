<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A physical room. `number` is its label and is stored only here.
 *
 * @property int $id
 * @property int $property_id
 * @property int $room_type_id
 * @property int|null $room_group_id
 * @property string $number
 * @property string|null $print_label The label of this room on the House status report when it differs from its room type's (1KING+TWIN).
 * @property int $position
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read int $beds_count Set by withCount('beds').
 */
#[Fillable(['room_type_id', 'room_group_id', 'number', 'print_label', 'position', 'archived_at'])]
class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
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

    /**
     * @return BelongsTo<RoomGroup, $this>
     */
    public function roomGroup(): BelongsTo
    {
        return $this->belongsTo(RoomGroup::class);
    }

    /**
     * @return HasMany<Bed, $this>
     */
    public function beds(): HasMany
    {
        return $this->hasMany(Bed::class);
    }

    /**
     * @return HasOne<RoomStatus, $this>
     */
    public function status(): HasOne
    {
        return $this->hasOne(RoomStatus::class);
    }

    /**
     * @return HasMany<RoomCleaning, $this>
     */
    public function cleanings(): HasMany
    {
        return $this->hasMany(RoomCleaning::class);
    }

    /**
     * @return HasMany<RoomBlock, $this>
     */
    public function blocks(): HasMany
    {
        return $this->hasMany(RoomBlock::class);
    }

    /**
     * @return HasMany<RoomOwnerContract, $this>
     */
    public function ownerContracts(): HasMany
    {
        return $this->hasMany(RoomOwnerContract::class);
    }

    /** @return BelongsToMany<PropertyCost, $this> */
    public function propertyCosts(): BelongsToMany
    {
        return $this->belongsToMany(PropertyCost::class, 'property_cost_rooms')->withPivot('property_id');
    }

    /**
     * @param  Builder<Room>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * @param  Builder<Room>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }
}
