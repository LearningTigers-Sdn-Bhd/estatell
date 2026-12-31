<?php

namespace App\Data\Reservations;

use App\Models\UnitNight;
use App\Services\Folio\StayAmount;
use Spatie\LaravelData\Data;

/**
 * One night of a unit. Expects `room`, `bed` and `ratePlan` to be loaded. `isCharged` says its room line is posted.
 * `excluding` and `including` are its amounts without and with percentage taxes, sent only with `ReservationUnitData::$taxAmounts`.
 */
class ReservationNightData extends Data
{
    public function __construct(
        public int $id,
        public string $date,
        public ?string $assigned,
        public string $ratePlan,
        public string $amount,
        public bool $isOverridden,
        public bool $isCharged,
        public ?string $excluding = null,
        public ?string $including = null,
    ) {}

    public static function fromModel(UnitNight $night, bool $isCharged = false, ?StayAmount $taxAmount = null): self
    {
        return new self(
            id: $night->id,
            date: $night->date->toDateString(),
            assigned: $night->room->number ?? $night->bed?->label,
            ratePlan: $night->ratePlan->name,
            amount: $night->amount,
            isOverridden: $night->override_amount !== null,
            isCharged: $isCharged,
            excluding: $taxAmount?->excluding,
            including: $taxAmount?->including,
        );
    }
}
