<?php

namespace App\Actions\UnitOwners;

use App\Models\RoomOwnerContract;

readonly class RoomOwnerResult
{
    public function __construct(
        public ?RoomOwnerContract $contract = null,
        public ?string $refusal = null,
    ) {}
}
