<?php

namespace App\Services\ExtraBeds;

use App\Data\ExtraBeds\ExtraBedAssignmentData;
use App\Data\ExtraBeds\ExtraBedStockRowData;
use App\Data\Shared\BadgeData;
use App\Enums\UnitStatus;
use App\Models\ExtraBed;
use App\Models\Property;
use App\Models\UnitExtraBed;
use App\Services\Reservations\ReservationRoomBox;
use Carbon\CarbonImmutable;

/**
 * Front desk › Extra beds: how many of each type are free on each night, and which rooms have them. It reads only.
 * See docs/39-extra-beds/01-overview.md#tracking-page.
 */
class ExtraBedBoard
{
    public const int NIGHTS = 14;

    public function __construct(private ExtraBedAvailability $availability, private ReservationRoomBox $roomBox) {}

    /**
     * A type turned off shows only while a room has one.
     *
     * @return list<ExtraBedStockRowData>
     */
    public function stock(Property $property, CarbonImmutable $from): array
    {
        $types = $property->extraBeds()->ordered()->get();
        $assigned = $this->availability->assigned(array_values(array_map(intval(...), $types->modelKeys())), $from, $from->addDays(self::NIGHTS));

        return array_values($types
            ->filter(fn (ExtraBed $type): bool => $type->active || array_sum($assigned[$type->id]) > 0)
            ->map(fn (ExtraBed $type): ExtraBedStockRowData => new ExtraBedStockRowData(
                id: $type->id,
                name: $type->name,
                quantity: $type->quantity,
                active: $type->active,
                free: array_values(array_map(fn (int $count): int => max(0, $type->quantity - $count), $assigned[$type->id])),
            ))
            ->all());
    }

    /**
     * The beds in rooms on any night shown, in date order.
     *
     * @return list<ExtraBedAssignmentData>
     */
    public function assignments(Property $property, CarbonImmutable $from, bool $canViewGuest): array
    {
        $beds = UnitExtraBed::query()
            ->whereHas('reservationUnit', fn ($units) => $units->where('property_id', $property->id)->whereIn('status', UnitStatus::holdingInventory()))
            ->whereDate('starts_on', '<', $from->addDays(self::NIGHTS)->toDateString())
            ->whereDate('ends_on', '>', $from->toDateString())
            ->with(['extraBed', 'unitGuest.guest', 'reservationUnit.reservation', 'reservationUnit.roomType'])
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get();
        $rooms = $this->roomBox->lastNightAssignmentsForUnits(array_values($beds->map(fn (UnitExtraBed $bed): int => $bed->reservation_unit_id)->unique()->all()));

        return array_values($beds->map(fn (UnitExtraBed $bed): ExtraBedAssignmentData => new ExtraBedAssignmentData(
            id: $bed->id,
            name: $bed->extraBed->name,
            room: $rooms[$bed->reservation_unit_id] ?? __(':type, no room yet', ['type' => $bed->reservationUnit->roomType->name]),
            guest: $canViewGuest ? $bed->unitGuest?->guest->full_name : null,
            reservationId: $bed->reservationUnit->reservation_id,
            reference: $bed->reservationUnit->reservation->reference,
            startsOn: $bed->starts_on->toDateString(),
            endsOn: $bed->ends_on->toDateString(),
            status: BadgeData::fromUnitStatus($bed->reservationUnit->status),
        ))->all());
    }
}
