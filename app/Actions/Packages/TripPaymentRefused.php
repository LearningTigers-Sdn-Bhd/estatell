<?php

namespace App\Actions\Packages;

use RuntimeException;

/**
 * Thrown inside the transaction when one lodge's payment or refund is refused, so every share rolls back.
 */
final class TripPaymentRefused extends RuntimeException
{
    public function __construct(public readonly string $refusal, public readonly ?string $lodgeName)
    {
        parent::__construct($refusal);
    }
}
