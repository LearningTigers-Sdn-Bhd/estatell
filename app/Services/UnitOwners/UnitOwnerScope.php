<?php

namespace App\Services\UnitOwners;

use App\Enums\SellUnit;
use App\Enums\UnitStatus;
use App\Models\RoomOwnerContract;
use App\Models\UnitOwner;
use App\Models\UnitOwnerUser;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The one place that decides which rows a unit owner sees. Every owner page reads through it, so the isolation rules
 * live here and nowhere else: a room counts only inside the dates of an ownership of this owner, and only units that
 * hold a room are read. It joins no guest, reservation, folio or payment table. See
 * docs/36-unit-owners/04-owner-portal.md#isolation.
 *
 * Window rule: a night dated `d` belongs to an ownership when `starts_on <= d` and (`ends_on` is null or `d <= ends_on`).
 * The exclusion constraint on `room_owner_contracts` gives a night at most one owner, so the joins never double a row.
 */
class UnitOwnerScope
{
    /**
     * The unit statuses an owner sees: units that hold the room. Cancelled and No-show are left out.
     *
     * @var list<string>
     */
    public const array VISIBLE_STATUSES = ['confirmed', 'checked_in', 'checked_out'];

    /** @var Collection<int, RoomOwnerContract>|null */
    private ?Collection $contracts = null;

    private function __construct(private readonly UnitOwner $owner) {}

    public static function forLink(UnitOwnerUser $link): self
    {
        $link->loadMissing('unitOwner');

        return new self($link->unitOwner);
    }

    public static function forOwner(UnitOwner $owner): self
    {
        return new self($owner);
    }

    public function owner(): UnitOwner
    {
        return $this->owner;
    }

    public function propertyId(): int
    {
        return $this->owner->property_id;
    }

    /**
     * Every ownership of this owner at the property, oldest first, with the room and its room type.
     *
     * @return Collection<int, RoomOwnerContract>
     */
    public function contracts(): Collection
    {
        return $this->contracts ??= RoomOwnerContract::query()
            ->where('property_id', $this->owner->property_id)
            ->where('unit_owner_id', $this->owner->id)
            ->whereHas('room', fn ($rooms) => $rooms->where('property_id', $this->owner->property_id)
                ->whereHas('roomType', fn ($types) => $types->where('property_id', $this->owner->property_id)->where('sell_unit', SellUnit::Room->value)))
            ->with([
                'room:id,property_id,room_type_id,number,archived_at',
                'room.roomType:id,property_id,name,sell_unit',
            ])
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get();
    }

    /**
     * The ids of every room the owner owns, or owned, at any date.
     *
     * @return list<int>
     */
    public function roomIds(): array
    {
        return array_values($this->contracts()->pluck('room_id')->unique()->all());
    }

    public function ownsRoom(int $roomId): bool
    {
        return in_array($roomId, $this->roomIds(), true);
    }

    /**
     * Unit nights of the owner: in a room of the owner, inside an ownership window, on a unit that is Confirmed,
     * Checked in or Checked out. The builder selects nothing: callers pick explicit columns from `unit_nights` and
     * `reservation_units` and never a guest column.
     */
    public function nights(): Builder
    {
        return DB::table('unit_nights')
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->join('room_owner_contracts', fn (JoinClause $join) => $join
                ->on('room_owner_contracts.room_id', '=', 'unit_nights.room_id')
                ->where('room_owner_contracts.unit_owner_id', $this->owner->id)
                ->where('room_owner_contracts.property_id', $this->owner->property_id)
                ->whereColumn('unit_nights.date', '>=', 'room_owner_contracts.starts_on')
                ->where(fn ($ends) => $ends->whereNull('room_owner_contracts.ends_on')->orWhereColumn('unit_nights.date', '<=', 'room_owner_contracts.ends_on')))
            ->where('reservation_units.property_id', $this->owner->property_id)
            ->whereIn('reservation_units.status', self::VISIBLE_STATUSES)
            ->whereIn('unit_nights.room_id', $this->roomIdsSoldAsRoom());
    }

    /**
     * Room blocks (not ended) on the owner's rooms that overlap an ownership window. A block can reach past the window:
     * callers clip it to the dates they show. The builder selects nothing.
     */
    public function blocks(): Builder
    {
        return DB::table('room_blocks')
            ->join('room_owner_contracts', fn (JoinClause $join) => $join
                ->on('room_owner_contracts.room_id', '=', 'room_blocks.room_id')
                ->where('room_owner_contracts.unit_owner_id', $this->owner->id)
                ->where('room_owner_contracts.property_id', $this->owner->property_id)
                ->whereColumn('room_blocks.ends_on', '>=', 'room_owner_contracts.starts_on')
                ->where(fn ($ends) => $ends->whereNull('room_owner_contracts.ends_on')->orWhereColumn('room_blocks.starts_on', '<=', 'room_owner_contracts.ends_on')))
            ->where('room_blocks.property_id', $this->owner->property_id)
            ->whereIn('room_blocks.room_id', $this->roomIdsSoldAsRoom())
            ->whereNull('room_blocks.bed_id')
            ->whereNull('room_blocks.completed_at');
    }

    /**
     * Subquery of the rooms whose room type sells the whole room. Bed room types are never shown to an owner.
     */
    private function roomIdsSoldAsRoom(): Builder
    {
        return DB::table('rooms')
            ->join('room_types', 'room_types.id', '=', 'rooms.room_type_id')
            ->where('rooms.property_id', $this->owner->property_id)
            ->where('room_types.sell_unit', SellUnit::Room->value)
            ->select('rooms.id');
    }

    /**
     * Whether the unit status is one an owner sees.
     */
    public static function isVisibleStatus(UnitStatus $status): bool
    {
        return in_array($status->value, self::VISIBLE_STATUSES, true);
    }
}
