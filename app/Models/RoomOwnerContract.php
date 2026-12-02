<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\RoomOwnerContractFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One ownership: a unit (room) owned by one unit owner from `starts_on` to `ends_on` (null while open). A room has at
 * most one ownership at any date. A night dated `d` belongs to it when `starts_on <= d` and (`ends_on` is null or
 * `d <= ends_on`). See docs/36-unit-owners/02-data-model.md.
 *
 * @property int $id
 * @property int $property_id
 * @property int $room_id
 * @property int $unit_owner_id
 * @property string $owner_share_percent
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'room_id', 'unit_owner_id', 'starts_on', 'ends_on', 'owner_share_percent'])]
class RoomOwnerContract extends Model
{
    /** @use HasFactory<RoomOwnerContractFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'owner_share_percent' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** @return BelongsTo<UnitOwner, $this> */
    public function unitOwner(): BelongsTo
    {
        return $this->belongsTo(UnitOwner::class);
    }

    /**
     * Ownerships whose dates contain the date.
     *
     * @param  Builder<RoomOwnerContract>  $query
     */
    public function scopeCurrent(Builder $query, CarbonImmutable $date): void
    {
        $query->whereDate('starts_on', '<=', $date)
            ->where(fn (Builder $ends) => $ends->whereNull('ends_on')->orWhereDate('ends_on', '>=', $date));
    }

    /**
     * Ownerships with no end date.
     *
     * @param  Builder<RoomOwnerContract>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('ends_on');
    }
}
