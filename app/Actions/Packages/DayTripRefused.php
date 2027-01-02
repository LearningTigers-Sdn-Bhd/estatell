<?php

namespace App\Actions\Packages;

use RuntimeException;

/**
 * Thrown inside `AddDayTrip`'s transaction to roll back the trip and the event already made.
 */
class DayTripRefused extends RuntimeException
{
    public function __construct(public readonly DayTripResult $result)
    {
        parent::__construct((string) $result->refusal);
    }
}
