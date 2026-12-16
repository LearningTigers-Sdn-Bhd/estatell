<?php

namespace App\Actions\FrontDesk;

use App\Actions\Facilities\FacilityBookingsMoved;
use Brick\Money\Money;

/**
 * What `ChangeGroupDates` returns: how many units changed dates, how many of them have added nights that could not
 * keep their room or bed, and the sums of the changed units' night amounts before and after, or a refusal code with
 * the unit that caused it, and the facility bookings that moved with the new dates. A refusal means nothing was written.
 */
class ChangeGroupDatesResult
{
    public const REFUSAL_NO_UNITS = 'no_units_selected';

    public const REFUSAL_SHORTER_IN_HOUSE = 'shorter_in_house';

    private function __construct(
        public readonly ?string $refusal,
        public readonly int $changed = 0,
        public readonly int $unassignedUnits = 0,
        public readonly ?Money $previousTotal = null,
        public readonly ?Money $newTotal = null,
        public readonly ?int $failedUnitId = null,
        public readonly ?string $failedUnit = null,
        public readonly FacilityBookingsMoved $facilityBookings = new FacilityBookingsMoved,
    ) {}

    public static function done(int $changed, int $unassignedUnits, Money $previousTotal, Money $newTotal, ?FacilityBookingsMoved $facilityBookings = null): self
    {
        return new self(null, $changed, $unassignedUnits, $previousTotal, $newTotal, facilityBookings: $facilityBookings ?? FacilityBookingsMoved::none());
    }

    /**
     * @param  string|null  $unit  The label of the unit that refused, for the message.
     */
    public static function refused(string $refusal, ?int $unitId = null, ?string $unit = null): self
    {
        return new self($refusal, failedUnitId: $unitId, failedUnit: $unit);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
