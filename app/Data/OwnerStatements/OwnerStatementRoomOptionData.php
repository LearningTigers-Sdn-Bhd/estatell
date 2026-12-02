<?php

namespace App\Data\OwnerStatements;

use Spatie\LaravelData\Data;

class OwnerStatementRoomOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $number,
        public string $roomTypeName,
    ) {}
}
