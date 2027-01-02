<?php

namespace App\Data\ExtraBeds;

use App\Models\UnitExtraBed;
use Spatie\LaravelData\Data;

/**
 * One assigned extra bed on the reservation page. Expects `extraBed` and `unitGuest.guest` to be loaded.
 */
class UnitExtraBedData extends Data
{
    public function __construct(
        public int $id,
        public int $unitId,
        public string $unitLabel,
        public int $extraBedId,
        public string $name,
        public string $startsOn,
        public string $endsOn,
        public int $nights,
        public string $unitAmount,
        public ?int $unitGuestId,
        public ?string $guest,
        /** In the room before the business date, so its first night is fixed. */
        public bool $started,
        /** The unit is open with a night left, and the feature is on. */
        public bool $canChange,
    ) {}

    public static function fromModel(UnitExtraBed $bed, string $unitLabel, bool $canViewGuest, string $today, bool $canChange): self
    {
        return new self(
            id: $bed->id,
            unitId: $bed->reservation_unit_id,
            unitLabel: $unitLabel,
            extraBedId: $bed->extra_bed_id,
            name: $bed->extraBed->name,
            startsOn: $bed->starts_on->toDateString(),
            endsOn: $bed->ends_on->toDateString(),
            nights: (int) $bed->starts_on->diffInDays($bed->ends_on),
            unitAmount: $bed->unit_amount,
            unitGuestId: $bed->unit_guest_id,
            guest: $canViewGuest ? $bed->unitGuest?->guest->full_name : null,
            started: $bed->starts_on->toDateString() < $today,
            canChange: $canChange,
        );
    }
}
