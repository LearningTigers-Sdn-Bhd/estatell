<?php

namespace App\Actions\Packages;

use RuntimeException;

/**
 * Thrown inside `SettleTripToCityLedger`'s transaction when a folio step refuses after the first write, so every write
 * rolls back. The Action turns it into its result.
 */
class TripSettlementRefused extends RuntimeException
{
    public function __construct(public readonly SettleTripResult $result)
    {
        parent::__construct((string) $result->refusal);
    }
}
