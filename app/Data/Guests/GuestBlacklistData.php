<?php

namespace App\Data\Guests;

use Spatie\LaravelData\Data;

/**
 * Another property of the group that blacklisted the guest, and why.
 */
class GuestBlacklistData extends Data
{
    public function __construct(
        public string $propertyName,
        public ?string $reason,
    ) {}
}
