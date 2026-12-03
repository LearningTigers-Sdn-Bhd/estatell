<?php

namespace App\Actions\Packages;

use RuntimeException;

/**
 * Thrown inside `CreatePackageBooking`'s transaction to roll back every stay already booked.
 */
class PackageRefused extends RuntimeException
{
    public function __construct(public readonly PackageBookingResult $result)
    {
        parent::__construct((string) $result->refusal);
    }
}
