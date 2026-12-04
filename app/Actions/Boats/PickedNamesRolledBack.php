<?php

namespace App\Actions\Boats;

use RuntimeException;

/** Rolls back the boats and crew a refused save added by name (`SaveWithPickedNames`). It carries the refusal. */
final class PickedNamesRolledBack extends RuntimeException
{
    public function __construct(public readonly SailingResult $result)
    {
        parent::__construct((string) $result->refusal);
    }
}
