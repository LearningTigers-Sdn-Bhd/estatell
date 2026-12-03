<?php

namespace App\Actions\UnitOwners;

use App\Enums\UnitOwnerLoginOutcome;
use App\Enums\UnitOwnerLoginRefusal;
use App\Models\UnitOwnerUser;

readonly class UnitOwnerLoginResult
{
    public function __construct(
        public UnitOwnerLoginOutcome $outcome,
        public ?UnitOwnerUser $link = null,
        public ?UnitOwnerLoginRefusal $refusal = null,
    ) {}

    public static function refused(UnitOwnerLoginRefusal $refusal): self
    {
        return new self(UnitOwnerLoginOutcome::Refused, refusal: $refusal);
    }
}
