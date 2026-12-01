<?php

namespace App\Actions\Transportation;

use App\Models\ReservationUnit;
use RuntimeException;

/**
 * Thrown inside `SetTransportLegs` when one unit's leg is refused, so the whole batch rolls back. It never leaves the
 * Action.
 */
class UnitLegRefused extends RuntimeException
{
    public function __construct(public readonly TransportLegResult $result, public readonly ReservationUnit $unit)
    {
        parent::__construct((string) $result->refusal);
    }
}
