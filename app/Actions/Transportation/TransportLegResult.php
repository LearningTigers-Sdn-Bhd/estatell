<?php

namespace App\Actions\Transportation;

/**
 * What `SetTransportLeg`, `ClearTransportLeg` and `SyncLegCharge` return: done, or the refusal code. A refusal writes
 * and logs nothing. `detail` is words for a refusal that names the departure and date (`departure_cancelled`).
 * `postedChargeKept` is true when a charge row already on the folio was kept, so staff must reverse it there.
 * `TransportLegRefusals` has the words. Replaced `BoatTripResult` and `UnitTransferResult` (for legs) in step 11.
 */
class TransportLegResult
{
    public const REFUSAL_MODE_OFF = 'mode_off';

    public const REFUSAL_UNIT_NOT_OPEN = 'unit_not_open';

    public const REFUSAL_DAY_USE = 'day_use';

    public const REFUSAL_CHARGE_TYPE = 'charge_type';

    public const REFUSAL_DEPARTURE_NOT_FOUND = 'departure_not_found';

    public const REFUSAL_DEPARTURE_CANCELLED = 'departure_cancelled';

    public const REFUSAL_ROUTE_NOT_FOUND = 'route_not_found';

    public const REFUSAL_TIME_REQUIRED = 'time_required';

    public const REFUSAL_CHARGE_NOT_FOUND = 'charge_not_found';

    /** A part outside 1 to 5, or a boat leg past part 1. */
    public const REFUSAL_PART_NOT_ALLOWED = 'part_not_allowed';

    /** Part 2 or later with no part before it: parts have no gaps. */
    public const REFUSAL_PREVIOUS_PART_MISSING = 'previous_part_missing';

    private function __construct(
        public readonly ?string $refusal,
        public readonly bool $postedChargeKept = false,
        public readonly ?string $detail = null,
    ) {}

    public static function done(bool $postedChargeKept = false): self
    {
        return new self(null, $postedChargeKept);
    }

    public static function refused(string $refusal, ?string $detail = null): self
    {
        return new self($refusal, detail: $detail);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
