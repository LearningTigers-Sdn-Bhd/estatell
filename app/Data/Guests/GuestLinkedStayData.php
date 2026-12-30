<?php

namespace App\Data\Guests;

use App\Data\Shared\BadgeData;
use App\Enums\StayType;
use App\Models\ReservationUnit;
use App\Services\Guests\GuestStayHistory;
use Spatie\LaravelData\Data;

/**
 * One stay of the same person at another property of the group. It has no booking, source or spend, because those stay at
 * that property. Built from a unit of `GuestStayHistory::atOtherProperties()`, which loads its relations.
 */
class GuestLinkedStayData extends Data
{
    public function __construct(
        public int $unitId,
        public string $propertyName,
        public string $arrival,
        public string $departure,
        public bool $isDayUse,
        public string $roomType,
        public BadgeData $status,
        public int $nights,
    ) {}

    public static function fromUnit(ReservationUnit $unit): self
    {
        return new self(
            unitId: $unit->id,
            propertyName: $unit->property->name,
            arrival: $unit->arrival_date->toDateString(),
            departure: $unit->departure_date->toDateString(),
            isDayUse: $unit->stay_type === StayType::DayUse,
            roomType: $unit->roomType->name,
            status: BadgeData::fromUnitStatus($unit->status),
            nights: app(GuestStayHistory::class)->nights($unit),
        );
    }
}
