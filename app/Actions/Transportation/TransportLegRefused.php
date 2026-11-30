<?php

namespace App\Actions\Transportation;

use RuntimeException;

/**
 * Thrown inside a leg transaction when a later step refuses (the charge, or one leg of a batch), so every write rolls
 * back. The Action catches it and returns the refusal. It never leaves the Action.
 */
class TransportLegRefused extends RuntimeException
{
    public function __construct(public readonly string $refusal, public readonly ?string $detail = null)
    {
        parent::__construct($refusal);
    }
}
