<?php

namespace App\Actions\ExtraBeds;

use RuntimeException;

/** Rolls back a half-written change of an extra bed. The Action turns it into its result. */
class UnitExtraBedRefused extends RuntimeException
{
    public function __construct(public readonly UnitExtraBedResult $result)
    {
        parent::__construct((string) $result->refusal);
    }
}
