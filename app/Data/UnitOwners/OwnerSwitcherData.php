<?php

namespace App\Data\UnitOwners;

use Spatie\LaravelData\Data;

/**
 * One property in the owner portal's property switcher.
 */
class OwnerSwitcherData extends Data
{
    public function __construct(
        public string $code,
        public string $name,
        public ?string $logoUrl,
    ) {}
}
