<?php

namespace App\Data\ExtraBeds;

use Carbon\CarbonImmutable;

/**
 * An extra bed to assign to a room. `unitAmount` null takes the type's own price. `unitGuestId` is a guest already in
 * the room. `addAdult` or `addChildAge` adds one more guest to the room with the bed.
 */
final readonly class NewUnitExtraBedData
{
    public function __construct(
        public int $extraBedId,
        public CarbonImmutable $startsOn,
        public CarbonImmutable $endsOn,
        public ?string $unitAmount = null,
        public ?int $unitGuestId = null,
        public bool $addAdult = false,
        public ?int $addChildAge = null,
    ) {}
}
