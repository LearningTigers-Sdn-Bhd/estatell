<?php

namespace App\Data\UnitOwners;

use Spatie\LaravelData\Data;

/**
 * One Pending link on the owner portal home, waiting for Accept or Decline.
 */
class OwnerInvitationData extends Data
{
    public function __construct(
        public int $linkId,
        public string $propertyName,
        public string $unitOwnerName,
    ) {}
}
