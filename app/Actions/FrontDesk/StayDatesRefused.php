<?php

namespace App\Actions\FrontDesk;

use RuntimeException;

/**
 * Thrown inside `ChangeUnitDates`' transaction when a step refuses after an earlier write (the early departure of an
 * in-house unit after its add-ons moved), so the transaction rolls back. `ChangeUnitDates` catches it and returns
 * `result`.
 */
class StayDatesRefused extends RuntimeException
{
    public function __construct(public readonly StayDatesResult $result)
    {
        parent::__construct((string) $result->refusal);
    }
}
